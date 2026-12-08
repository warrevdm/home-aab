<?php

declare(strict_types=1);

function stromerResponse(int $code, string $state, string $message): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode(['state' => $state, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function stromerField(string $key, int $maxLength): string
{
    $value = $_POST[$key] ?? null;
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || trim($value) === '' || mb_strlen($value) > $maxLength) {
        stromerResponse(422, 'invalid', 'Controleer de klantgegevens, het onderwerp en de mailtekst.');
    }
    return trim($value);
}

function stromerEmailDesign(string $subject, string $body, string $model, string $purchase): array
{
    // The local HTML file owns the same layout and photographs used by the offline preview and Outlook export.
    $page = file_get_contents(__DIR__ . '/stromer-actie.html');
    if ($page === false || !preg_match('~<script id="mailDesign" type="text/plain">\s*(.*?)\s*</script>~s', $page, $layout)) {
        throw new RuntimeException('Het Stromer-mailsjabloon ontbreekt.');
    }
    $attachments = [];
    foreach (['brandLogo' => ['aab-logo', 'png'], 'campaignPhoto' => ['stromer-rit', 'jpeg']] as $element => [$cid, $type]) {
        $pattern = '~<img\b[^>]*\bid="' . $element . '"[^>]*\bsrc="data:image/' . $type . ';base64,([A-Za-z0-9+/=]+)"~';
        if (!preg_match($pattern, $page, $image)) throw new RuntimeException('Er ontbreekt een afbeelding in de Stromer-mail.');
        $attachments[] = [
            '@odata.type' => '#microsoft.graph.fileAttachment', 'name' => $cid . '.' . $type,
            'contentType' => 'image/' . $type, 'contentId' => $cid, 'isInline' => true, 'contentBytes' => $image[1],
        ];
    }
    $body = preg_replace('~\nhttps://www\.aertsactionbike\.be/nl/customer/contact\?id=2$~D', '', $body);
    $paragraphs = [];
    foreach (preg_split('/\n[ \t]*\n(?:[ \t]*\n)*/', $body) as $paragraph) {
        $paragraphs[] = '<p style="margin:0 0 15px;">' . str_replace("\n", '<br>', e($paragraph)) . '</p>';
    }
    $html = strtr($layout[1], [
        '[[SUBJECT]]' => e($subject), '[[MESSAGE]]' => implode('', $paragraphs),
        '[[MODEL]]' => e($model), '[[PURCHASE]]' => e($purchase),
        '[[LOGO]]' => 'cid:aab-logo', '[[PHOTO]]' => 'cid:stromer-rit',
    ]);
    return [$html, $attachments];
}

function sendStromerMail(): never
{
    $user = authCurrentUser();
    if ($user === null) stromerResponse(401, 'login', 'Je sessie is verlopen. Meld je opnieuw aan om te versturen.');
    if (!authVerifyCsrf(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : null)) {
        stromerResponse(403, 'login', 'Heropen de mailingtool om je sessie te vernieuwen. Kopieer eerst eventuele tekstwijzigingen.');
    }
    $id = stromerField('draft_id', 32);
    $name = stromerField('customer_name', 100);
    $email = stromerField('customer_email', 190);
    $subject = stromerField('subject', 180);
    $body = str_replace(["\r\n", "\r"], "\n", stromerField('body', 6000));
    $models = ['ST2' => 'ST2', 'ST3' => 'ST3', 'both' => 'ST2 en ST3'];
    $purchases = ['private' => 'Particulier', 'lease' => 'Leasing'];
    $model = $models[stromerField('model', 8)] ?? null;
    $purchase = $purchases[stromerField('purchase', 8)] ?? null;
    if (!preg_match('/\A[a-f0-9]{32}\z/', $id) || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || preg_match('/[\x00-\x1f\x7f]/', $subject . $name) || $model === null || $purchase === null) {
        stromerResponse(422, 'invalid', 'Controleer naam, e-mailadres, fietskeuze, aankoopvorm en onderwerp.');
    }

    $fingerprint = hash('sha256', serialize([$name, $email, $subject, $body, $model, $purchase]));
    $previous = $_SESSION['stromer_deliveries'][$id] ?? null;
    $success = 'Microsoft 365 heeft je mail voor ' . $email . ' aanvaard voor verzending.';
    $unknown = 'De verzending is nog niet bevestigd. Controleer Verzonden items vóór je een nieuw concept maakt.';
    if ($previous !== null) {
        if (!hash_equals($previous['content'], $fingerprint)) {
            stromerResponse(409, 'uncertain', 'Voor dit concept is al een verzending gestart. Controleer eerst Verzonden items.');
        }
        if ($previous['state'] === 'sent') stromerResponse(200, 'sent', $success);
        stromerResponse(409, 'uncertain', $unknown);
    }

    $item = 'Stromer ' . $model;
    $note = 'Stromer-actie · ' . $purchase;
    $userId = (int) $user['id'];
    $logResult = static function (string $status, ?string $detail = null) use ($userId, $name, $email, $item, $note, $subject): void {
        try {
            authLogMail($userId, $name, $email, $item, $note, $subject, 'graph', $status, $detail);
            authAudit('stromer_graph_' . $status, null, $userId);
        } catch (Throwable $e) {
            error_log('Stromer-mailhistoriek kon niet worden bijgewerkt: ' . $e->getMessage());
        }
    };
    if (!defined('INTERNAL_SEND_ENABLED') || INTERNAL_SEND_ENABLED !== true || graphConfigurationError() !== null) {
        $logResult('failed', 'Microsoft 365-verzending is niet geconfigureerd.');
        stromerResponse(503, 'failed', 'Rechtstreeks versturen is hier nog niet ingesteld. Je kunt het Outlook-concept downloaden.');
    }
    try {
        [$html, $attachments] = stromerEmailDesign($subject, $body, $model, $purchase);
    } catch (RuntimeException $error) {
        stromerResponse(503, 'failed', $error->getMessage());
    }
    [$ok, $token] = requestGraphToken();
    if (!$ok) {
        $logResult('failed', $token);
        stromerResponse(502, 'failed', 'Aanmelden bij Microsoft 365 lukte niet. Je concept is bewaard op deze pagina.');
    }

    // Save before calling Graph so an interrupted request or a double click cannot resubmit the same draft.
    $_SESSION['stromer_deliveries'][$id] = ['content' => $fingerprint, 'state' => 'pending'];
    session_write_close();
    [$sent, $error, $uncertain] = sendViaGraph($token, $email, $subject, $html, $attachments);
    authSessionStart();
    if ($sent) {
        $_SESSION['stromer_deliveries'][$id] = ['content' => $fingerprint, 'state' => 'sent'];
        $logResult('sent');
        stromerResponse(200, 'sent', $success);
    }
    if ($uncertain) {
        $logResult('failed', 'Verzendstatus onbevestigd. ' . $error);
        stromerResponse(502, 'uncertain', $unknown);
    }
    $logResult('failed', $error);
    unset($_SESSION['stromer_deliveries'][$id]);
    stromerResponse(502, 'failed', 'Microsoft 365 heeft de mail geweigerd. Je kunt de gegevens nakijken of een Outlook-concept downloaden.');
}

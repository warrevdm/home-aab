<?php

declare(strict_types=1);

function cleanHeaderValue(string $value): string
{
    return trim(str_replace(["\r", "\n"], '', $value));
}

function buildEml(string $name, string $email, string $subject, string $htmlBody, string $textBody): string
{
    $boundary = 'aab_' . bin2hex(random_bytes(16));
    $fromName = cleanHeaderValue(MAIL_FROM_NAME);
    $fromAddress = cleanHeaderValue(MAIL_FROM_ADDRESS);
    $toAddress = cleanHeaderValue($email);
    $encodedSubject = mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
    $encodedFromName = mb_encode_mimeheader($fromName, 'UTF-8', 'B', "\r\n");

    $headers = [
        'X-Unsent: 1',
        'From: ' . $encodedFromName . ' <' . $fromAddress . '>',
        'To: ' . $toAddress,
        'Subject: ' . $encodedSubject,
        'Date: ' . date(DATE_RFC2822),
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];

    $eml = implode("\r\n", $headers) . "\r\n\r\n";
    $eml .= '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n";
    $eml .= quoted_printable_encode($textBody) . "\r\n\r\n";
    $eml .= '--' . $boundary . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n";
    $eml .= quoted_printable_encode($htmlBody) . "\r\n\r\n--" . $boundary . "--\r\n";
    return $eml;
}

function downloadEml(string $name, string $email, string $subject, string $htmlBody, string $textBody, string $mailType = 'bike', bool $fallback = false): never
{
    $eml = buildEml($name, $email, $subject, $htmlBody, $textBody);
    $safeFilename = preg_replace('/[^a-zA-Z0-9_-]+/', '-', strtolower($name));
    $prefix = match ($mailType) {
        'collect_go' => 'collect-go-klaar-',
        'stromer' => 'stromer-opvolging-',
        default => 'nieuwe-fiets-klaar-',
    };
    $filename = ($fallback ? 'fallback-' : '') . $prefix . trim((string) $safeFilename, '-') . '.eml';
    header('Content-Type: message/rfc822');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($eml));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo $eml;
    exit;
}

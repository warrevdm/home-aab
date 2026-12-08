<?php

declare(strict_types=1);

require __DIR__ . '/src/auth.php';
require __DIR__ . '/src/stromer-mail.php';
require __DIR__ . '/src/eml.php';

$user = authRequireLogin();
header('Cache-Control: no-store, private');

function formText(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim(str_replace(["\r\n", "\r"], "\n", $value)) : '';
}

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$lead = [];
foreach (['first_name', 'email', 'model', 'purchase', 'size', 'stock'] as $field) {
    $lead[$field] = formText($field);
}
$sender = trim((string) $user['name']);
$draftKey = hash('sha256', serialize([$lead, $sender]));
$draft = null;
$errors = [];
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!authVerifyCsrf(formText('csrf_token'))) {
        http_response_code(403);
        $errors[] = 'Je sessie is verlopen. Herlaad de pagina en probeer opnieuw.';
    } elseif (!in_array(formText('action'), ['generate', 'download'], true)) {
        http_response_code(400);
        $errors[] = 'Kies een actie voor het concept.';
    } else {
        if ($lead['first_name'] === '' || mb_strlen($lead['first_name']) > 80 || str_contains($lead['first_name'], "\n")) {
            $errors[] = 'Vul de voornaam voor de aanhef in (maximaal 80 tekens).';
        }
        if (!filter_var($lead['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($lead['email']) > 190) {
            $errors[] = 'Vul een geldig e-mailadres in.';
        }
        if (!isset(STROMER_MODELS[$lead['model']], STROMER_PURCHASE[$lead['purchase']])) {
            $errors[] = 'Kies het model en de voorkeur voor kopen of leasen.';
        }
        if (mb_strlen($lead['size']) > 25 || str_contains($lead['size'], "\n") || mb_strlen($lead['stock']) > 500) {
            $errors[] = 'Gebruik maximaal 25 tekens voor de framemaat en 500 voor de voorraad.';
        }
        if (!$errors) {
            $draft = buildStromerDraft($lead, $sender);
            if (formText('action') === 'download') {
                if (!hash_equals($draftKey, formText('draft_key'))) {
                    $notice = 'De klantgegevens zijn gewijzigd. Controleer het bijgewerkte concept.';
                } else {
                    $draft = ['subject' => formText('subject'), 'body' => formText('body')];
                    if ($draft['subject'] === '' || mb_strlen($draft['subject']) > 180 || preg_match('/[[:cntrl:]]/', $draft['subject'])) {
                        $errors[] = 'Gebruik één onderwerpregel van maximaal 180 tekens.';
                    }
                    if ($draft['body'] === '' || mb_strlen($draft['body']) > 10000) {
                        $errors[] = 'Vul een mailtekst in van maximaal 10.000 tekens.';
                    }
                    if (!$errors) {
                        downloadEml($lead['first_name'], $lead['email'], $draft['subject'], stromerDraftHtml($draft['body']), $draft['body'], 'stromer');
                    }
                }
            }
        }
    }
}
?>
<!doctype html>
<html lang="nl-BE">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Stromer-opvolging | Aerts Action Bike</title>
    <link rel="stylesheet" href="assets/style.css?v=20260825-comms1">
    <link rel="stylesheet" href="assets/stromer-opvolging.css">
    <script src="assets/stromer-opvolging.js" defer></script>
</head>
<body>
<header class="topbar app-topbar stromer-topbar">
    <div class="topbar-brand">
        <img src="assets/aab-logo.svg" alt="Aerts Action Bike">
        <div><strong>Interne mailingtool</strong><small><?= esc($sender) ?></small></div>
    </div>
    <nav class="topbar-actions">
        <a class="button button-secondary" href="/home/">Dashboard</a>
        <a class="button button-secondary" href="communication-dashboard.php">Communicatie</a>
        <?php if (($user['role'] ?? '') === 'admin'): ?><a class="button button-secondary" href="admin.php">Gebruikersbeheer</a><?php endif; ?>
        <a class="button button-secondary" href="logout.php">Uitloggen</a>
    </nav>
</header>
<?php require __DIR__ . '/src/mail-navigation.php'; ?>
<main class="stromer-shell">
    <h1>Persoonlijke Stromer-mail</h1>
    <p class="stromer-intro">Neem de antwoorden van de klant over en maak een concept voor de ST2- en ST3-actie.</p>
    <?php if ($errors): ?>
        <div class="alert error" role="alert"><?php foreach ($errors as $error): ?><div><?= esc($error) ?></div><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if ($notice !== ''): ?><p class="alert success" role="status"><?= esc($notice) ?></p><?php endif; ?>
    <form class="stromer-columns" method="post" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= esc(authCsrfToken()) ?>">
        <section class="panel stromer-card" id="lead-fields" aria-labelledby="aanvraag-titel">
            <h2 id="aanvraag-titel">Aanvraag</h2>
            <details id="import-panel" hidden>
                <summary>Antwoorden uit het leadformulier plakken</summary>
                <label for="lead-paste">Gekopieerde formulierantwoorden</label>
                <textarea id="lead-paste" rows="4" maxlength="4000" placeholder="Plak hier de veldnamen en antwoorden uit het formulier."></textarea>
                <button class="button button-secondary" type="button" id="import-lead">Neem antwoorden over</button>
                <p class="stromer-status" id="import-status" role="status"></p>
            </details>
            <div class="stromer-grid">
                <div class="field"><label for="first_name">Voornaam</label><input id="first_name" name="first_name" required maxlength="80" value="<?= esc($lead['first_name']) ?>"></div>
                <div class="field"><label for="email">E-mailadres</label><input id="email" name="email" type="email" required maxlength="190" value="<?= esc($lead['email']) ?>"></div>
                <div class="field"><label for="model">Modelvoorkeur</label>
                    <select id="model" name="model" required><option value="">Kies een model</option>
                        <?php foreach (STROMER_MODELS as $value => $label): ?><option value="<?= $value ?>"<?= $value === $lead['model'] ? ' selected' : '' ?>><?= esc($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field"><label for="purchase">Kopen of leasen</label>
                    <select id="purchase" name="purchase" required><option value="">Kies een voorkeur</option>
                        <?php foreach (STROMER_PURCHASE as $value => $label): ?><option value="<?= $value ?>"<?= $value === $lead['purchase'] ? ' selected' : '' ?>><?= esc($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <details<?= $lead['size'] !== '' || $lead['stock'] !== '' ? ' open' : '' ?>>
                <summary>Framemaat of nagekeken voorraad toevoegen</summary>
                <div class="field"><label for="size">Bekende framemaat <span>(optioneel)</span></label><input id="size" name="size" maxlength="25" value="<?= esc($lead['size']) ?>" placeholder="Bijvoorbeeld M"></div>
                <div class="field"><label for="stock">Wat staat er in de winkel? <span>(optioneel)</span></label><textarea id="stock" name="stock" rows="3" maxlength="500" aria-describedby="stock-hint"><?= esc($lead['stock']) ?></textarea><small id="stock-hint">Noteer alleen wat je hebt nagekeken. Je tekst komt letterlijk in de mail.</small></div>
            </details>
            <div class="stromer-actions">
                <button type="submit" class="button button-primary" name="action" value="generate">Maak concept</button>
                <?php if ($draft !== null): ?><a href="stromer-opvolging.php" class="button button-secondary">Nieuwe aanvraag</a><?php endif; ?>
            </div>
        </section>
        <section class="panel stromer-card stromer-draft" aria-labelledby="concept-titel">
            <h2 id="concept-titel">Conceptmail</h2>
            <?php if ($draft === null): ?>
                <p>Na het aanmaken kun je hier het onderwerp en de mailtekst aanpassen.</p>
            <?php else: ?>
                <p class="stromer-recipient"><strong>Aan</strong> <?= esc($lead['email']) ?></p>
                <p class="stromer-status" id="draft-status" role="status"></p>
                <input type="hidden" name="draft_key" value="<?= esc($draftKey) ?>">
                <div class="field"><label for="subject">Onderwerp</label><input id="subject" name="subject" maxlength="180" value="<?= esc($draft['subject']) ?>"></div>
                <div class="field"><label for="body">Mailtekst</label><textarea id="body" name="body" rows="15" maxlength="10000"><?= esc($draft['body']) ?></textarea></div>
                <div class="stromer-actions">
                    <button class="button button-secondary" type="button" id="copy-draft" hidden>Kopieer mailtekst</button>
                    <button class="button button-primary" id="download-draft" type="submit" name="action" value="download">Download Outlook-concept (.eml)</button>
                </div>
            <?php endif; ?>
        </section>
    </form>
</main>
</body>
</html>

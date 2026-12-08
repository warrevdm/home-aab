<?php
$mailPages = [
    ['index.php', 'system-bike', '🚲', 'Nieuwe fiets', 'Afhaling met afspraak'],
    ['collect-go.php', 'system-collect', '📦', 'Collect & Go', 'Product ophalen zonder afspraak'],
    ['stromer-opvolging.php', 'system-bike', '✉', 'Stromer-opvolging', 'Persoonlijke mail voor ST2 en ST3'],
];
$currentMailPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
?>
<nav class="topbar-systems" aria-label="Kies mailsysteem" style="width:min(1120px,calc(100% - 32px));margin:12px auto 0;justify-content:center;flex-wrap:wrap;">
    <?php foreach ($mailPages as [$href, $class, $icon, $title, $description]): ?>
        <a class="topbar-system <?= $class ?><?= $href === $currentMailPage ? ' active' : '' ?>" href="<?= $href ?>"<?= $href === $currentMailPage ? ' aria-current="page"' : '' ?>>
            <span class="system-icon" aria-hidden="true"><?= $icon ?></span>
            <span class="system-copy"><strong><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></strong><small><?= $description ?></small></span>
        </a>
    <?php endforeach; ?>
</nav>

<?php

declare(strict_types=1);

const STROMER_MODELS = [
    'st2' => 'ST2',
    'st3' => 'ST3',
    'both' => 'ST2 en ST3',
    'open' => 'Nog geen modelkeuze',
];
const STROMER_PURCHASE = [
    'buy' => 'Kopen',
    'lease' => 'Leasen',
    'open' => 'Nog niet beslist',
];
const STROMER_CONTACT = 'https://www.aertsactionbike.be/nl/customer/contact?id=2';

function buildStromerDraft(array $lead, string $sender): array
{
    $models = $lead['model'] === 'open' ? 'de Stromer-actie' : 'de Stromer ' . STROMER_MODELS[$lead['model']];
    $offer = match ($lead['purchase']) {
        'buy' => 'Bij aankoop krijg je € 1.000 korting per fiets op de ST2 en ST3 uit onze winkelvoorraad in Kalmthout.',
        'lease' => 'Ook bij leasing krijg je € 1.000 korting per fiets op de ST2 en ST3 uit onze winkelvoorraad in Kalmthout. We helpen je graag met een offerte voor je leasepartner.',
        'open' => 'Of je nu koopt of leaset, je krijgt € 1.000 korting per fiets op de ST2 en ST3 uit onze winkelvoorraad in Kalmthout.',
    };

    $paragraphs = [
        'Dag ' . $lead['first_name'] . ',',
        "Bedankt voor je interesse in {$models}. {$offer} De actie loopt zolang de voorraad strekt.",
    ];
    if ($lead['stock'] !== '') {
        $paragraphs[] = "Ik heb de winkelvoorraad voor je nagekeken.\n" . $lead['stock'];
    }

    if ($lead['size'] === '') {
        $paragraphs[] = 'Welke framemaat zoek je? Antwoord gerust met je maat of je lengte. Dan bekijk ik welke uitvoering bij je past.';
    } elseif ($lead['stock'] === '') {
        $paragraphs[] = 'Ik kijk voor je na welke uitvoeringen er nog in maat ' . $lead['size'] . ' beschikbaar zijn. Wil je me intussen iets meegeven over de uitrusting die je zoekt? Antwoord gerust op deze mail.';
    } else {
        $paragraphs[] = 'Je zoekt maat ' . $lead['size'] . '. Wil je de opties even samen bespreken? Antwoord gerust op deze mail.';
    }

    $paragraphs[] = "Sportieve groeten,\n" . ($sender === '' ? '' : $sender . "\n") . "Aerts Action Bike\n" . STROMER_CONTACT;
    return ['subject' => 'Je aanvraag voor ' . $models, 'body' => implode("\n\n", $paragraphs)];
}

function stromerDraftHtml(string $text): string
{
    $safeText = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $contactLink = '<a href="' . STROMER_CONTACT . '">' . STROMER_CONTACT . '</a>';
    return '<!doctype html><html lang="nl-BE"><body style="font-family:Arial,sans-serif;line-height:1.55">'
        . nl2br(str_replace(STROMER_CONTACT, $contactLink, $safeText), false) . '</body></html>';
}

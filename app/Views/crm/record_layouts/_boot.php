<?php
/**
 * Δεδομένα διάταξης σελίδας εγγραφής για τον browser (35-record-layouts.js).
 * @var string $entity
 * @var array  $row
 * @var array  $cfValues
 */
use App\Crm\RecordLayouts;

if (!RecordLayouts::exists($entity)) {
    return;
}
?>
<script type="application/json" data-rl-boot><?= json_encode(RecordLayouts::boot($entity, $row, $cfValues ?? []), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<template data-rl-icons><?= RecordLayouts::iconSprites() ?></template>

<?php
declare(strict_types=1);

// Zentrale Textverwaltung (nur Deutsch). Texte sind nach Bereichen in eigene Dateien aufgeteilt.
return array_merge(
    require __DIR__ . '/de_core.php',
    require __DIR__ . '/de_ui.php',
    require __DIR__ . '/de_js.php',
    require __DIR__ . '/de_setup.php'
);

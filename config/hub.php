<?php

// The hub plugin version this server ships with (plugins/hub), named on every
// API response so an older CLI can warn (ReportHubPluginVersion).
$manifest = json_decode((string) file_get_contents(base_path('plugins/hub/.claude-plugin/plugin.json')), true);

return [
    'plugin_version' => is_array($manifest) && is_string($manifest['version'] ?? null) ? $manifest['version'] : null,
];

<?php

declare(strict_types=1);

// Router pro vestavěný server PHP: statické soubory z repozitáře (node_modules, assets, dist),
// ostatní jde na front controller
$root = dirname(__DIR__, 2);
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

$types = ['js' => 'text/javascript', 'mjs' => 'text/javascript', 'css' => 'text/css', 'map' => 'application/json', 'svg' => 'image/svg+xml'];
$file = match (true) {
	str_starts_with($path, '/node_modules/'), str_starts_with($path, '/assets/'), str_starts_with($path, '/dist/') => $root . $path,
	default => null,
};
if ($file !== null) {
	$real = realpath($file);
	if ($real === false || !str_starts_with($real, $root . '/') || !is_file($real)) {
		http_response_code(404);
		return true;
	}
	header('Content-Type: ' . ($types[pathinfo($real, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
	readfile($real);
	return true;
}

require __DIR__ . '/index.php';

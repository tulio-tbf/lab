<?php

declare(strict_types=1);

require __DIR__ . '/LabPlaywright.php';

if ($argc < 2 || $argc > 3 || !preg_match('~^https?://[^/]+~i', $argv[1])) {
    fwrite(STDERR, "Uso: php screenshot.php URL [arquivo.png]\n");
    exit(2);
}

$file = $argv[2] ?? 'web-qa-artifacts/wordpress-home.png';
$directory = dirname($file);
try {
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException("Falha ao criar $directory");
    }
    $qa = new LabPlaywright(
        getenv('QA_HOST') ?: 'web-qa',
        (int) (getenv('QA_PORT') ?: 3000),
        getenv('QA_PLAYWRIGHT_VERSION') ?: '1.65.1',
    );
    try {
        $page = $qa->page($qa->browser());
        $status = $qa->goto($page, $argv[1]);
        $qa->screenshot($page, $file);
        echo "HTTP " . ($status ?? 'desconhecido') . " | $file\n";
    } finally {
        $qa->close();
    }
    exit($status >= 200 && $status < 400 ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, "Web QA: {$error->getMessage()}\n");
    exit(1);
}

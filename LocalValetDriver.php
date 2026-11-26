<?php

use Valet\Drivers\ValetDriver;

/**
 * Hanya untuk pengembangan lokal dengan Laravel Herd / Valet.
 * Herd mencari folder public/, sedangkan proyek ini memakai public_html/
 * agar sama dengan struktur shared hosting. File ini tidak perlu diunggah ke hosting.
 */
class LocalValetDriver extends ValetDriver
{
    public function serves(string $sitePath, string $siteName, string $uri): bool
    {
        return file_exists($sitePath . '/public_html/index.php');
    }

    public function isStaticFile(string $sitePath, string $siteName, string $uri)/*: string|false */
    {
        $file = $sitePath . '/public_html' . $uri;

        // Sama seperti di hosting: file PHP dan dotfile (.htaccess) tidak dilayani sebagai file statis.
        if ($this->isActualFile($file)
            && !str_ends_with($file, '.php')
            && !str_starts_with(basename($file), '.')) {
            return $file;
        }

        return false;
    }

    public function frontControllerPath(string $sitePath, string $siteName, string $uri): ?string
    {
        $front = $sitePath . '/public_html/index.php';

        $_SERVER['SCRIPT_FILENAME'] = $front;
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['DOCUMENT_ROOT'] = $sitePath . '/public_html';
        $_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] ?? $siteName;

        return $front;
    }
}

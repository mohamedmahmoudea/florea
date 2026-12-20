<?php

namespace Tests\Feature;

use Tests\TestCase;

class DeployConfigTest extends TestCase
{
    private function yml(): string
    {
        return str_replace("\r\n", "\n", file_get_contents(base_path('../.cpanel.yml')));
    }

    public function test_cpanel_yml_is_safe(): void
    {
        $y = $this->yml();
        $this->assertStringContainsString('/opt/cpanel/ea-php83/root/usr/bin/php', $y);
        $this->assertStringContainsString('/opt/cpanel/composer/bin/composer', $y);
        $this->assertStringContainsString('migrate --force', $y);
        $this->assertStringNotContainsString('db:seed', $y);
        $this->assertStringNotContainsString('migrate:fresh', $y);
        $this->assertStringNotContainsString('rm -', $y);
    }

    public function test_cpanel_yml_task_order(): void
    {
        $y = $this->yml();
        $order = [
            'composer install --no-dev --optimize-autoloader',
            'florea:init-env',
            'migrate --force',
            'florea:import-catalog --if-empty',
            'storage:link',
            'florea:prune-uploads',
            'config:cache',
            'route:cache',
            'view:cache',
        ];
        $last = -1;
        foreach ($order as $needle) {
            $pos = strpos($y, $needle);
            $this->assertNotFalse($pos, "missing task: {$needle}");
            $this->assertGreaterThan($last, $pos, "{$needle} is out of order");
            $last = $pos;
        }
        // storage:link must stay idempotent (a second deploy must not fail on an existing link)
        $this->assertStringContainsString('[ -L public/storage ] ||', $y);
        $this->assertStringContainsString('florea:init-env && $PHP artisan migrate --force && $PHP artisan florea:import-catalog --if-empty', $y);
        $this->assertStringStartsWith("---\ndeployment:\n  tasks:\n", $y);
    }

    private function parseEnv(string $file): array
    {
        $out = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (str_starts_with(trim($line), '#') || ! str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $out[trim($k)] = trim($v, " \t\"");
        }

        return $out;
    }

    public function test_production_example_has_no_secret_values(): void
    {
        $e = $this->parseEnv(base_path('.env.production.example'));
        foreach (['APP_KEY', 'DB_PASSWORD', 'SETUP_TOKEN'] as $k) {
            $this->assertArrayHasKey($k, $e);
            $this->assertSame('', $e[$k], "$k must be empty in the template");
        }
        $this->assertSame('production', $e['APP_ENV']);
        $this->assertSame('false', $e['APP_DEBUG']);
        $this->assertSame('https://admin.floreahandmade.com', $e['APP_URL']);
        $this->assertSame('https://floreahandmade.com', $e['STORE_URL']);
        $this->assertSame('https://floreahandmade.com,https://florea.rafeeqbooks.com,https://mohamedmahmoudea.github.io', $e['STORE_ORIGINS']);
        $this->assertSame('mariadb', $e['DB_CONNECTION']);
        $this->assertSame('true', $e['SESSION_SECURE_COOKIE']);
        $this->assertSame('database', $e['SESSION_DRIVER']);
        $this->assertSame('sync', $e['QUEUE_CONNECTION']);
        $this->assertSame('rafeeq63_florea', $e['DB_DATABASE']);
    }
}

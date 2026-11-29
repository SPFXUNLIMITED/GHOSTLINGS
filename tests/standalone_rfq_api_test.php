<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$fixtureDir = sys_get_temp_dir() . '/ghost-rfq-env-' . bin2hex(random_bytes(8));
if (!mkdir($fixtureDir, 0700)) {
    throw new RuntimeException('Unable to create the fixture directory.');
}

try {
    foreach (['standalone_rfq_api.php'] as $file) {
        if (!copy($root . '/' . $file, $fixtureDir . '/' . $file)) {
            throw new RuntimeException('Unable to copy ' . $file);
        }
    }

    $cases = [
        ['dotenv before authentication', 'fixture-key', null, 'fixture-key', false, 400,
            ['error' => 'Request body must be a JSON object.']],
        ['dotenv overrides process environment', 'dotenv-key', 'process-key', 'dotenv-key', false, 400,
            ['error' => 'Request body must be a JSON object.']],
        ['overridden process key is rejected', 'dotenv-key', 'process-key', 'process-key', false, 401,
            ['error' => 'Invalid or missing API key.']],
        ['process environment without dotenv key', null, 'process-key', 'process-key', false, 400,
            ['error' => 'Request body must be a JSON object.']],
        ['whitespace comments and equals', "  fixture=key  \n  # ignored=value\n\nignored line", null, 'fixture=key', false, 400,
            ['error' => 'Request body must be a JSON object.']],
        ['dotenv is never executed', "fixture-key\n<?php echo \"LEAK\";", null, 'wrong-key', false, 401,
            ['error' => 'Invalid or missing API key.']],
        ['ordinary missing configuration', null, null, '', false, 503,
            ['error' => 'API key is not configured.']],
        ['ordinary invalid authentication', 'fixture-key', null, 'wrong-key', false, 401,
            ['error' => 'Invalid or missing API key.']],
        ['authenticated diagnostic without database access', 'fixture-key', null, 'fixture-key', true, 200,
            ['api_key_present' => true]],
        ['missing-key diagnostic', null, null, '', true, 503,
            ['error' => 'API key is not configured.', 'api_key_present' => false]],
        ['invalid-key diagnostic preserves authentication', 'fixture-key', null, 'wrong-key', true, 401,
            ['error' => 'Invalid or missing API key.', 'api_key_present' => true]],
    ];

    foreach ($cases as [$name, $dotenvKey, $processKey, $providedKey, $debug, $status, $expected]) {
        $envFile = $fixtureDir . '/.env';
        if (file_put_contents($envFile, $dotenvKey === null ? '' : "  STANDALONE_TASK_API_KEY = $dotenvKey\n") === false) {
            throw new RuntimeException('Unable to write the fixture environment.');
        }
        $environment = $processKey === null ? [] : ['STANDALONE_TASK_API_KEY' => $processKey];
        $checkEnvironment = $name === 'dotenv before authentication';
        $code = '$_SERVER["REQUEST_METHOD"] = "POST";'
            . '$_SERVER["HTTP_X_API_KEY"] = ' . var_export($providedKey, true) . ';'
            . '$_GET = ' . var_export($debug ? ['debug_env' => '1'] : [], true) . ';'
            . 'register_shutdown_function(function () {'
            . 'fwrite(STDERR, "HTTP_STATUS=" . (http_response_code() ?: 200)'
            . ($checkEnvironment ? ' . ";ENV_SET=" . (getenv("STANDALONE_TASK_API_KEY") === "fixture-key" ? "yes" : "no")' : '')
            . ');'
            . '});'
            . 'require ' . var_export($fixtureDir . '/standalone_rfq_api.php', true) . ';';
        $process = proc_open(
            [PHP_BINARY, '-d', 'xdebug.mode=off', '-d', 'variables_order=GPCS', '-r', $code],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $fixtureDir,
            $environment
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to run ' . $name);
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        $expectedErrors = 'HTTP_STATUS=' . $status . ($checkEnvironment ? ';ENV_SET=yes' : '');
        if ($exitCode !== 0 || $errors !== $expectedErrors
            || $output !== json_encode($expected, JSON_THROW_ON_ERROR)) {
            throw new RuntimeException($name . ' failed: ' . $output . ' ' . $errors);
        }
        echo 'PASS: ' . $name . PHP_EOL;
    }
} finally {
    foreach (['standalone_rfq_api.php', '.env'] as $file) {
        $path = $fixtureDir . '/' . $file;
        if (is_file($path)) {
            unlink($path);
        }
    }
    rmdir($fixtureDir);
}

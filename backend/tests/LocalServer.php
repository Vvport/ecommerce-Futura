<?php

namespace Tests;

/** Sobe um servidor PHP local para os testes de verificação HTTP. */
trait LocalServer
{
    protected static $server;
    protected static string $base;

    public static function startServer(): void
    {
        if (static::$server) {
            return;
        }
        $port = random_int(20000, 40000);
        static::$server = proc_open(['php', '-S', "127.0.0.1:$port", __DIR__.'/fixtures/server.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, [...getenv(), 'PHP_CLI_SERVER_WORKERS' => '4']);
        static::$base = "http://127.0.0.1:$port";
        for ($i = 0; $i < 50 && ! @fsockopen('127.0.0.1', $port); $i++) {
            usleep(100000);
        }
    }

    public static function stopServer(): void
    {
        if (static::$server) {
            proc_terminate(static::$server);
            static::$server = null;
        }
    }

    protected static function setMode(string $mode): void
    {
        file_put_contents(sys_get_temp_dir().'/monitorly-test-mode', $mode);
    }
}

<?php
// Servidor de teste usado pelos testes de verificação HTTP
$mode = @file_get_contents(sys_get_temp_dir().'/monitorly-test-mode') ?: 'ok';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/dynamic') {
    $path = '/'.$mode;
}
switch ($path) {
    case '/ok': echo 'ok'; break;
    case '/page': header('Content-Type: text/html; charset=utf-8'); echo @file_get_contents(sys_get_temp_dir().'/monitorly-test-page'); break;
    case '/slow': usleep(400000); echo 'slow'; break;
    case '/hang': sleep(3); break;
    case '/500': http_response_code(500); break;
    case '/503': http_response_code(503); break;
    case '/404': http_response_code(404); break;
    case '/redir-same': header('Location: /ok', true, 301); break;
    case '/redir-loop': header('Location: /redir-loop', true, 302); break;
    default: echo 'ok';
}

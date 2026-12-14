<?php
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if (preg_match('#^/(includes|lib|database|\.claude|graphify-out|\.git)(/|$)#', $path)
    || preg_match('#^/(CLAUDE\.md|composer\.(json|lock)|router\.php)$#', $path)
    || preg_match('#\.(sql|md|env|log|ini|rar|zip)$#i', $path)
    || strpos($path, '..') !== false
    || (strpos($path, '/uploads/') === 0 && preg_match('#\.(php\d?|phtml|phar)$#i', $path))) {
    http_response_code(404);
    exit('404 Not Found');
}

return false;

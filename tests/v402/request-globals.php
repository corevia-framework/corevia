<?php
declare(strict_types=1);
namespace Corevia\Http;
require dirname(__DIR__, 2) . '/autoload.php';
// A real minimal-PHP subprocess disables this optional extension function.
if (function_exists('ctype_digit')) {
    throw new \RuntimeException('Run with -n -d disable_functions=ctype_digit.');
}
function getallheaders(): array
{
    return [];
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
foreach (['0', '000', '12', '64'] as $length) {
    $_SERVER['CONTENT_LENGTH'] = $length;
    if (Request::fromGlobals(64)->path !== '/') {
        throw new \RuntimeException('Valid length rejected.');
    }
}
foreach (
    ['', '65', '-1', '+1', '1e2', '1.0', ' 1', "1\n", '999999999999999999999999', '１２']
    as $length
) {
    $_SERVER['CONTENT_LENGTH'] = $length;
    $rejected = false;
    try {
        Request::fromGlobals(64);
    } catch (\LengthException) {
        $rejected = true;
    }
    if (!$rejected) {
        throw new \RuntimeException('Invalid length accepted.');
    }
}
unset($_SERVER['CONTENT_LENGTH']);
if (Request::fromGlobals(64)->body !== '') {
    throw new \RuntimeException('Default zero length failed.');
}
echo "PASS extension-free request parsing, ASCII lengths, malformed/oversized rejection and default length\n";

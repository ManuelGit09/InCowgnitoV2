<?php
/** One setting of the .env file. It is read again each time, so a new Gmail password works at once. */
function envValue(string $name): string
{
    $file = getenv('INCOW_ENV') ?: __DIR__ . '/../.env'; // INCOW_ENV is only set when testing
    return is_file($file) && preg_match("/^{$name}[ \\t]*=[ \\t]*(.*?)[ \\t\\r]*$/m", file_get_contents($file), $m) ? trim($m[1], "\"'") : '';
}

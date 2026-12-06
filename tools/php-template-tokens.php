<?php

declare(strict_types=1);

// Development-only tokenizer. It never executes the supplied template.
$segments = [];
$php = false;
$text = '';
foreach (token_get_all(stream_get_contents(STDIN)) as $token) {
    $id = is_array($token) ? $token[0] : null;
    $value = is_array($token) ? $token[1] : $token;
    if ($id === T_OPEN_TAG || $id === T_OPEN_TAG_WITH_ECHO) {
        if ($text !== '') {
            $segments[] = ['php' => false, 'text' => $text];
        }
        $text = '';
        $php = true;
    }
    $text .= $value;
    if ($id === T_CLOSE_TAG) {
        $segments[] = ['php' => true, 'text' => $text];
        $text = '';
        $php = false;
    }
}
if ($text !== '') {
    $segments[] = ['php' => $php, 'text' => $text];
}
echo json_encode($segments, JSON_THROW_ON_ERROR);

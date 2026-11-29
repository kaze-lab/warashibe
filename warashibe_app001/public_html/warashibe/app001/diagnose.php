<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

function respond(int $status, array $payload): never
{
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    http_response_code($status);
    echo $json;
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'method_not_allowed']);
}
$limit = 16 * 1024;
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $limit) {
    respond(413, ['error' => 'payload_too_large']);
}
$mediaType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
if ($mediaType !== 'application/json') {
    respond(415, ['error' => 'unsupported_media_type']);
}

try {
    $body = file_get_contents('php://input', false, null, 0, $limit + 1);
    if ($body === false) {
        throw new RuntimeException('Request read failed');
    }
    if (strlen($body) > $limit) {
        respond(413, ['error' => 'payload_too_large']);
    }
    try {
        $request = json_decode($body, false, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        respond(400, ['error' => 'invalid_json']);
    }
    if (!($request instanceof stdClass) || count((array) $request) !== 1
        || !(($request->answers ?? null) instanceof stdClass)) {
        respond(400, ['error' => 'invalid_answers']);
    }

    $private = dirname(__DIR__, 3) . '/app_private/warashibe/app001';
    require $private . '/questions.php';
    require $private . '/rules.php';
    require $private . '/prompt.php';
    $result = diagnose((array) $request->answers, $questions, $groups);
    respond(match ($result['error'] ?? null) {
        'invalid_answers' => 400,
        'missing_answers' => 422,
        default => 200,
    }, $result);
} catch (Throwable) {
    error_log('app001: diagnosis failed');
    respond(500, ['error' => 'server_error']);
}

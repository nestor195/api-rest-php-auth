<?php
declare(strict_types=1);

final class Response
{
    public static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        if ($status === 204) {
            exit;
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error(int $status, string $message, array $details = []): never
    {
        $body = ['error' => $message];
        if ($details) {
            $body['details'] = $details;
        }
        self::json($body, $status);
    }
}

<?php

namespace App\Traits;

trait ApiResponse
{
    protected function success(mixed $data = null, string $message = '', int $status = 200)
    {
        $payload = ['success' => true];
        if ($message !== '') $payload['message'] = $message;
        if (!is_null($data)) $payload['data'] = $data;
        return response()->json($payload, $status);
    }

    protected function error(string $message, string $code = '', int $status = 400)
    {
        $payload = ['success' => false, 'message' => $message];
        if ($code !== '') $payload['code'] = $code;
        return response()->json($payload, $status);
    }
}

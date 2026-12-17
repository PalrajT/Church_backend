<?php

namespace App\Helpers;

class ApiResponse
{
    /**
     * Send a standardized JSON response.
     *
     * @param  int  $code  HTTP status code
     * @param  mixed  $data  Response data
     * @param  string  $message  Response message
     * @param  bool  $is_validator  Whether this is a validation error
     */
    public static function send(int $code = 200, $data = null, string $message = '', bool $is_validator = false)
    {
        if ($message === '' && $code >= 500) {
            $message = 'Internal server error.';
        }

        if ($message !== '' && ! $is_validator) {
            $message = __($message);
        }

        $response = [
            'success' => in_array($code, [200, 201, 202], true),
            'data' => $data,
            'message' => $message,
        ];

        if ($is_validator) {
            $response['success'] = false;
        }

        return response()->json($response, $code);
    }
}
<?php
/**
 * JwtMiddleware - Verifikasi JWT (HS256) pada Service Pesanan
 * Memeriksa header Authorization Bearer, signature kriptografis, algoritma HS256, dan klaim exp.
 */

require_once __DIR__ . '/../../../vendor/autoload.php';

use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;

class JwtMiddleware
{
    private static function unauthorized(string $message, string $traceId): void
    {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status' => 'error',
            'message' => $message,
            'trace_id' => $traceId,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function verify(string $traceId): object
    {
        $authHeader = null;
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        foreach ($headers as $key => $value) {
            if (strtolower($key) === 'authorization') {
                $authHeader = trim((string) $value);
                break;
            }
        }

        if ($authHeader === null && !empty($_SERVER['HTTP_AUTHORIZATION'])) {
            $authHeader = trim((string) $_SERVER['HTTP_AUTHORIZATION']);
        }

        if ($authHeader === null || $authHeader === '') {
            self::unauthorized('Token JWT tidak tersedia pada header Authorization', $traceId);
        }

        if (!preg_match('/^Bearer\s+(\S+)$/i', $authHeader, $matches)) {
            self::unauthorized('Format Authorization harus berupa Bearer <token>', $traceId);
        }

        $token = $matches[1];
        $secret = getenv('JWT_SECRET') ?: '';
        if ($secret === '') {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status' => 'error',
                'message' => 'JWT_SECRET belum dikonfigurasi pada server',
                'trace_id' => $traceId,
            ]);
            exit;
        }

        try {
            // Memastikan header JWT menggunakan algoritma HS256 sebelum decode
            $parts = explode('.', $token);
            if (count($parts) !== 3) {
                self::unauthorized('Format token JWT tidak valid', $traceId);
            }
            $headerJson = base64_decode(strtr($parts[0], '-_', '+/'), true);
            $header = $headerJson ? json_decode($headerJson, true) : null;
            if (!is_array($header) || ($header['alg'] ?? '') !== 'HS256') {
                self::unauthorized('Algoritma JWT tidak sesuai (wajib HS256)', $traceId);
            }

            return JWT::decode($token, new Key($secret, 'HS256'));
        } catch (ExpiredException $e) {
            self::unauthorized('Token JWT telah kedaluwarsa', $traceId);
        } catch (SignatureInvalidException $e) {
            self::unauthorized('Signature token JWT tidak valid', $traceId);
        } catch (Throwable $e) {
            self::unauthorized('Token JWT tidak valid: ' . $e->getMessage(), $traceId);
        }
    }
}

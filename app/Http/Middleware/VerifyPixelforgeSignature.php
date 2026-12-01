<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyPixelforgeSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('pixelforge.webhook_secret');
        $parts = $this->parseHeader((string) $request->header('Pixelforge-Signature'));
        $timestamp = $parts['t'][0] ?? null;

        if ($secret === '' || ! ctype_digit((string) $timestamp)) {
            return $this->reject('Missing or malformed signature.');
        }

        if (abs(time() - (int) $timestamp) > config('pixelforge.webhook_tolerance_seconds')) {
            return $this->reject('Signature timestamp is outside the tolerance window.');
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        foreach ($parts['v1'] ?? [] as $signature) {
            if (hash_equals($expected, $signature)) {
                return $next($request);
            }
        }

        return $this->reject('Invalid signature.');
    }

    /** @return array<string, list<string>> */
    private function parseHeader(string $header): array
    {
        $parts = [];

        foreach (explode(',', $header) as $item) {
            [$key, $value] = array_pad(explode('=', trim($item), 2), 2, '');
            $parts[$key][] = $value;
        }

        return $parts;
    }

    private function reject(string $message): Response
    {
        return response()->json(['error' => $message], 400);
    }
}

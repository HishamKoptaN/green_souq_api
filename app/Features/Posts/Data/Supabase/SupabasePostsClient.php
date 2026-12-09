<?php

namespace App\Features\Posts\Data\Supabase;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SupabasePostsClient
{
    public function request(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        array $headers = [],
    ): Response {
        $url = (string) config('posts.supabase.url', '');
        $secretKey = (string) config('posts.supabase.secret_key', '');
        if ($url === '' || $secretKey === '') {
            throw new RuntimeException('Supabase posts is not configured');
        }

        $request = Http::acceptJson()
            ->asJson()
            ->withHeaders(array_merge([
                'apikey' => $secretKey,
                'Authorization' => 'Bearer '.$secretKey,
            ], $headers))
            ->timeout(max(1, (int) config('posts.supabase.timeout', 10)));

        $options = ['query' => $query];
        if ($body !== null) {
            $options['json'] = $body;
        }
        $response = $request->send(
            $method,
            rtrim($url, '/').'/rest/v1/'.$path,
            $options,
        );

        if ($response->failed()) {
            $message = $response->json('message');
            $detail = is_string($message) && $message !== '' ? ': '.$message : '';
            throw new RuntimeException('Supabase request failed ('.$response->status().')'.$detail);
        }

        return $response;
    }
}

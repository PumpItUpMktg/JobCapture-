<?php

namespace App\Integrations\Joby;

use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Joby over HTTP. Every call is `Authorization: Bearer <key>`; the key is bound to one organization and the
 * scopes it was created with (leads:read, files:read, clients:read, webhooks:manage for this seam). Errors
 * come back as {error, code, request_id}; a 429 carries Retry-After (one honoured retry). Lists are paged
 * with limit / offset / cursor and come newest first.
 */
final class HttpJobyClient implements JobyClient
{
    public function __construct(
        private readonly Http $http,
        private readonly string $apiKey,
        private readonly string $baseUrl = 'https://api.joby.io/v1',
        private readonly int $timeout = 30,
    ) {}

    public function lead(string $id): array
    {
        return (array) ($this->json($this->request()->get($this->url('/leads/'.rawurlencode($id))), 'lead')['data'] ?? []);
    }

    public function leads(array $filters = []): array
    {
        $json = $this->json($this->request()->get($this->url('/leads'), $filters), 'leads');
        $rows = $json['data'] ?? [];

        return [
            'data' => is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [],
            'next_cursor' => isset($json['next_cursor']) ? (string) $json['next_cursor'] : null,
        ];
    }

    public function leadFiles(string $id): array
    {
        $rows = $this->json($this->request()->get($this->url('/leads/'.rawurlencode($id).'/files')), 'lead files')['data'] ?? [];

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    public function leadComments(string $id, int $limit = 100): array
    {
        $rows = $this->json($this->request()->get($this->url('/leads/'.rawurlencode($id).'/comments'), ['limit' => $limit]), 'lead comments')['data'] ?? [];

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    public function client(string $id): ?array
    {
        $response = $this->request()->get($this->url('/clients/'.rawurlencode($id)));
        if ($response->status() === 404) {
            return null;
        }
        $data = $this->json($response, 'client')['data'] ?? null;

        return is_array($data) ? $data : null;
    }

    public function leadStatuses(): array
    {
        $rows = $this->json($this->request()->get($this->url('/lead_statuses'), ['limit' => 200]), 'lead statuses')['data'] ?? [];
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (! is_array($row) || ! isset($row['name'])) {
                continue;
            }
            $out[] = ['id' => (string) ($row['id'] ?? ''), 'name' => (string) $row['name'], 'active' => (bool) ($row['active'] ?? true)];
        }

        return $out;
    }

    public function download(string $url): ?string
    {
        // The download link is pre-signed by Joby — no Bearer header, it would only confuse a CDN.
        $response = $this->http->timeout($this->timeout)->get($url);

        return $response->successful() ? $response->body() : null;
    }

    public function createWebhook(string $url, array $events, string $description = ''): array
    {
        $payload = ['url' => $url, 'events' => array_values($events)];
        if ($description !== '') {
            $payload['description'] = mb_substr($description, 0, 200);
        }
        $data = $this->json($this->request()->post($this->url('/webhooks'), $payload), 'create webhook')['data'] ?? [];
        $data = is_array($data) ? $data : [];
        $id = (string) ($data['id'] ?? '');
        $secret = (string) ($data['secret'] ?? $data['signing_secret'] ?? '');
        if ($id === '' || $secret === '') {
            throw new JobyException('Joby created the webhook but did not return its id and signing secret.');
        }

        return ['id' => $id, 'secret' => $secret];
    }

    public function deleteWebhook(string $id): void
    {
        $response = $this->request()->delete($this->url('/webhooks/'.rawurlencode($id)));
        if (! $response->successful() && $response->status() !== 404) {
            throw $this->failure($response, 'delete webhook');
        }
    }

    public function testWebhook(string $id): array
    {
        $data = $this->json($this->request()->post($this->url('/webhooks/'.rawurlencode($id).'/test'), []), 'test webhook')['data'] ?? [];
        $data = is_array($data) ? $data : [];

        return [
            'delivered' => (bool) ($data['delivered'] ?? false),
            'status_code' => isset($data['status_code']) ? (int) $data['status_code'] : null,
            'error' => isset($data['error']) ? (string) $data['error'] : null,
        ];
    }

    private function request(): PendingRequest
    {
        return $this->http
            ->withToken($this->apiKey)
            ->acceptJson()
            ->timeout($this->timeout)
            ->retry(1, 1000, fn ($e, $request) => isset($e->response) && $e->response->status() === 429, throw: false);
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/').$path;
    }

    /** @return array<string, mixed> */
    private function json(Response $response, string $what): array
    {
        if (! $response->successful()) {
            throw $this->failure($response, $what);
        }
        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    private function failure(Response $response, string $what): JobyException
    {
        $body = $response->json();
        $code = is_array($body) ? (string) ($body['code'] ?? '') : '';
        $error = is_array($body) ? (string) ($body['error'] ?? '') : '';
        $hint = match ($code) {
            'unauthorized', 'api_key_revoked', 'api_key_expired' => 'the API key was rejected — create a new one in Joby (Settings → Developer Reference → API Keys)',
            'missing_scope' => 'the API key lacks a scope this needs (leads:read, files:read, clients:read, webhooks:manage)',
            'developer_api_disabled' => 'the Developer API is disabled on this Joby account',
            'rate_limited' => 'Joby rate-limited the key; it will be retried',
            default => $error !== '' ? $error : 'HTTP '.$response->status(),
        };

        return new JobyException("Joby {$what} failed: {$hint}".($code !== '' ? " [{$code}]" : ''));
    }
}

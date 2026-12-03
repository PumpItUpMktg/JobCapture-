<?php

namespace App\Http\Controllers\JobCapture;

use App\Http\Controllers\Controller;
use App\JobCapture\Joby\JobySettings;
use App\JobCapture\Joby\JobyWebhookVerifier;
use App\Jobs\ImportJobyLead;
use App\Models\JobyEvent;
use App\Models\Scopes\SiteScope;
use App\Models\Site;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /integrations/joby/{site} — Joby's signed deliveries for one tenant. The signature is checked against
 * the subscription secret on that tenant's Connection (fails closed); every accepted delivery is recorded as a
 * JobyEvent; a `lead.status_changed` into the tenant's completed status queues the import; a `ping` (the
 * test button) answers ok. Retried deliveries carrying the same id are answered from the record.
 */
final class JobyWebhookController extends Controller
{
    public function __invoke(Request $request, string $site, JobyWebhookVerifier $verifier): JsonResponse
    {
        $tenant = Site::withoutGlobalScopes()->find($site);
        $settings = $tenant === null ? null : JobySettings::forSite($tenant);
        if ($tenant === null || $settings === null) {
            return response()->json(['message' => 'Unknown subscription.'], 404);
        }

        $header = (string) config('jobcapture.joby.signature_header', 'X-Joby-Webhook-Signature');
        $signature = $request->header($header) ?? $request->header('X-Joby-Signature') ?? $request->header('X-Signature');
        if (! $verifier->verify((string) $request->getContent(), is_array($signature) ? ($signature[0] ?? null) : $signature, $settings->webhookSecret)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $payload = $request->json()->all();
        $event = (string) ($payload['event'] ?? $payload['type'] ?? $payload['event_type'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $eventId = isset($payload['id']) ? (string) $payload['id'] : (isset($payload['event_id']) ? (string) $payload['event_id'] : (isset($payload['delivery_id']) ? (string) $payload['delivery_id'] : null));
        $leadId = isset($data['id']) ? (string) $data['id'] : (isset($payload['lead_id']) ? (string) $payload['lead_id'] : null);
        $status = isset($data['status']) ? (string) $data['status'] : (isset($payload['changes']['status']['to']) ? (string) $payload['changes']['status']['to'] : null);
        if ($status === null && isset($data['changes']['status']['to'])) {
            $status = (string) $data['changes']['status']['to'];
        }

        if ($event === 'ping' || $event === '') {
            return response()->json(['ok' => true, 'event' => $event === '' ? 'ping' : $event]);
        }

        $completes = $event === 'lead.status_changed' && $leadId !== null && $settings->isCompleted($status);
        $record = null;
        try {
            $record = JobyEvent::withoutGlobalScope(SiteScope::class)->create([
                'site_id' => $tenant->id, 'event_id' => $eventId, 'event' => $event, 'lead_id' => $leadId, 'lead_status' => $status,
                'payload' => $payload, 'outcome' => $completes ? 'queued' : 'ignored',
                'note' => $completes ? null : ($event === 'lead.status_changed' ? 'status is not the completed status' : 'event not handled'),
                'received_at' => now(), 'processed_at' => $completes ? null : now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['ok' => true, 'duplicate' => true]);   // the same delivery again — already answered
        }

        if ($completes) {
            ImportJobyLead::dispatch($tenant->id, (string) $leadId, $record->id);
        }

        return response()->json(['ok' => true, 'queued' => $completes], $completes ? 202 : 200);
    }
}

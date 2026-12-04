# Capture sync API (for the Expo app)

Base URL: `https://piu-jobcapture.com/capture/api` in production (`APP_URL` + `/capture/api`). JSON in and out unless noted. All job and upload endpoints need the device token:
`Authorization: Bearer <token>`. The token names the company, so every call only ever sees that company's data,
and a tech only sees their own jobs and uploads. Rate limit: `JOBCAPTURE_API_PER_MINUTE` per device (default
120), then `429`.

## Sign in

| Call | Body | Answer |
|---|---|---|
| `POST /auth/request-code` | `{ "device": "<device id from the invite link>" }` | `200 { "delivered": true }`: a 6-digit code goes to the tech's email |
| `POST /auth/redeem` | `{ "device": "…", "code": "123456" }` | `200 { "token": "…", "tech": "Mike R." }` or `401` |

The token stays valid until the office signs the phone out or locks the tech. Then every call answers `401`;
send the tech back to sign in.

## Create a job (idempotent)

`POST /jobs` with header `Idempotency-Key: <uuid made on the phone when the job is saved>` (or the same value as
`client_ref` in the body).

```json
{
  "raw_description": "Replaced the sump pump and check valve.",
  "client_name_full": "Jane Homeowner",
  "client_name_display": "Jane H.",
  "lat": 40.3101, "lng": -75.1299,
  "address": "12 Main St, Doylestown, PA 18901",
  "performed_at": "2026-04-14",
  "job_types": [{ "label": "Sump Pump Replacement", "slug": "sump-pump-replacement", "job_type_id": "01J…" }]
}
```

- `201 { "id", "client_ref", "status": "captured", "placed": true, "replayed": false }`: job made.
- `200 { …same id…, "replayed": true }`: this key was already used, and this is the job it made. Never a second job.
- `placed: false` means the job has no location yet; the office sets it in review.
- `GET /options` returns the company's services for the `job_types` picker.
- The old inline `photos` (base64) field still works for the web capture app. The Expo app should send media
  through uploads instead.

## Upload a photo or video (resumable)

1. **Register** the file: `POST /jobs/{job}/uploads`

   ```json
   { "upload_key": "<uuid per file>", "kind": "photo|video", "tag": "before|after",
     "filename": "IMG_0001.HEIC", "mime": "image/jpeg", "size": 2483021, "sha256": "<hex, recommended>" }
   ```

   `201` (new) or `200` (this `upload_key` was already registered for this job, same upload back):
   `{ "id", "upload_key", "kind", "tag", "size", "offset": 0, "status": "receiving", "media_id": null, "error": null, "chunk_size": 8388608 }`

2. **Send chunks** in order: `PATCH /uploads/{id}` with headers `Upload-Offset: <byte offset of this chunk>` and
   `Content-Type: application/offset+octet-stream`. The body is the raw bytes, at most `chunk_size`.

   | Answer | Meaning | Phone does |
   |---|---|---|
   | `200 { "result": "accepted", "offset": N }` | kept | send the next chunk from `N` |
   | `200 { "result": "duplicate" }` | already had this exact chunk (a retry) | carry on from `offset` |
   | `409 { "result": "conflict", "offset": N }` | wrong offset | resume from `N` |
   | `413` | chunk larger than `chunk_size` | send smaller chunks |
   | `400` | no `Upload-Offset` header | |

   When the last byte arrives, `status` becomes `processing` and then `completed` (with `media_id`) or `failed`
   (with `error`).

3. **Resume after a drop:** `GET /uploads/{id}` returns `offset`. Send from there. Chunks are kept on the
   server, so an upload can be resumed from any network, hours later.

On arrival the file is checked against `size` and `sha256`, then cleaned: photos are re-encoded with all EXIF
removed and stamped with the job's public (offset) location, and videos have their location, make, model and
recording time stripped. It is then stored in the company's folder.

Failure messages (`error`):
- checksum mismatch: send the file again under a new `upload_key`
- not a photo or video the server can read
- the job already has 3 photos
- video over `JOBCAPTURE_MAX_VIDEO_MB` (also refused at registration)

## Job status

`GET /jobs/{job}/status`

```json
{
  "id": "01J…", "client_ref": "…", "status": "review", "status_label": "In review",
  "review": "in_review",
  "reject_reason": null,
  "photo_count": 2, "video_count": 1,
  "uploads": [{ "id": "…", "kind": "photo", "status": "completed", "offset": 2483021, "size": 2483021, "media_id": "…" }],
  "all_uploaded": true,
  "updated_at": "2026-12-04T14:03:00+00:00"
}
```

`review` is one of:
- `in_review`: with the office
- `approved`: approved or publishing
- `rejected`: sent back, with `reject_reason`
- `published`: live
- `not_captured`: assigned, not done yet

`GET /jobs` lists the tech's open jobs (assigned and captured).

## Phone-side rules
- Make the `Idempotency-Key` and each file's `upload_key` once, when the tech saves, and store them with the
  queued item. Reuse them on every retry. That is what makes retries safe.
- Create the job first, then register and upload its files.
- Poll `GET /jobs/{job}/status` (for example on app open and pull-to-refresh) for review state. There is no push yet.

# R2: one folder per client, dedicated buckets when you want them

Every client company's files live in its own folder: `clients/{account}/sites/{site}/jobs/{job}/…` for job
photos and videos, and `clients/{account}/library/…` for its photo library. By default every client's folder
sits in the main bucket. Any client can later get a bucket of its own. Its files are copied there under the
same names, and the app switches that client over.

Live links never break during a move: files are **copied**, the app's records are pointed at the new place,
and the old copy stays until you have re-pushed the posts and cleaned up.

## One-time setup on your Cloudflare account
1. **R2, then Create bucket:** for example `piu-jobcapture-media` (the main bucket).
2. **R2, then Manage R2 API Tokens, then Create API token:**
   - Permission: **Object Read & Write**.
   - Scope: **Apply to all buckets in this account**, so client buckets you add later work with the same key.
   - Copy the **Access Key ID**, the **Secret Access Key** and the **S3 endpoint**
     (`https://<your account id>.r2.cloudflarestorage.com`).
3. **Bucket, then Settings, then Custom Domains, then Add:** `media.piu-jobcapture.com`.
4. **Laravel Cloud env vars** (production), then redeploy:
   ```
   R2_ACCESS_KEY_ID=…
   R2_SECRET_ACCESS_KEY=…
   R2_ENDPOINT=https://<account id>.r2.cloudflarestorage.com
   R2_BUCKET=piu-jobcapture-media
   R2_PUBLIC_URL=https://media.piu-jobcapture.com
   R2_DEFAULT_REGION=auto
   ```
   If the current files are in a different bucket or Cloudflare account, copy them into this bucket first
   (Cloudflare's **Super Slurper** migration in R2 does it). Do that before switching the variables, so
   nothing is missing.

## Move existing files into client folders (once, after the merge)
```
php artisan jobcapture:media-move-to-client-folders                        # counts only
php artisan jobcapture:media-move-to-client-folders --execute --republish  # copy, repoint, re-push live posts
php artisan jobcapture:media-cleanup-moved --days=14 --execute             # two weeks later: delete old copies
```

## Give a client its own bucket
1. Cloudflare R2: create the bucket (for example `client-acme-roofing`). The API token above already covers it.
2. Bucket, then Custom Domains: connect a hostname on a domain in your Cloudflare account, for example
   `acme-media.piu-jobcapture.com`. Use one level below the domain; Cloudflare's free certificate doesn't cover
   `acme.media.piu-jobcapture.com`.
3. Run:
   ```
   php artisan jobcapture:media-bucket <account id> client-acme-roofing https://acme-media.piu-jobcapture.com            # counts only
   php artisan jobcapture:media-bucket <account id> client-acme-roofing https://acme-media.piu-jobcapture.com --execute --republish
   ```
   New uploads for that client go straight to its bucket from then on.
4. Two weeks later: `php artisan jobcapture:media-cleanup-moved --execute`.

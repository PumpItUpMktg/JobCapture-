# Custom domain: piu-jobcapture.com

| Host | Serves | Set up in |
|---|---|---|
| `piu-jobcapture.com` | the Laravel app: admin console, tech capture app, phone API (`/capture/api`), Joby webhooks | Laravel Cloud |
| `media.sandhogworks.com` | photos and videos (the R2 bucket's public address; any Cloudflare zone on the same account works) | Cloudflare R2 |

The app builds every link from two settings: `APP_URL` (sign-in links, emails, the phone API base) and
`R2_PUBLIC_URL` (image and video links). Nothing else names a domain. The WordPress plugin is push-only (the app
calls it), so it needs no change.

## 1. App domain (Laravel Cloud + Cloudflare DNS)
1. Laravel Cloud: open the production environment, then **Network settings** and **Add domain**. Enter
   `piu-jobcapture.com`. Pick the www redirect you want, and say Cloudflare manages DNS.
2. Cloudflare, DNS for `piu-jobcapture.com`: add exactly the records Laravel Cloud shows. That is usually a
   CNAME at `@` (Cloudflare flattens it), plus an ownership TXT `_cf-custom-hostname` and `_acme-challenge`
   records if shown. Type names without the domain suffix. Keep `_acme-challenge` records **DNS only** (grey
   cloud).
3. Back in Laravel Cloud, press **Refresh** until the domain shows **Connected** (usually within about 15
   minutes).

## 2. Media domain (Cloudflare R2)
1. Cloudflare: **R2 object storage**, open the bucket, then **Settings**, **Custom Domains**, **Add**. Enter
   `media.sandhogworks.com` and **Connect Domain**. R2 adds the DNS record itself. Wait for **Active**.
2. Leave the bucket's **Public Development URL** (r2.dev) **on** for now. Posts already on client sites link
   to it, and those links keep working while it is on.

## 3. Environment variables (Laravel Cloud, production)
```
APP_URL=https://piu-jobcapture.com
R2_PUBLIC_URL=https://media.sandhogworks.com
```
Redeploy so config is rebuilt. Links in production are always https.

## 4. Move existing posts onto the media domain
New publishes use `media.sandhogworks.com` straight away. To move posts already live:
```
php artisan jobcapture:republish-live            # counts, changes nothing
php artisan jobcapture:republish-live --execute  # re-pushes every live job, all clients (never re-shares to social)
```
Once that has run and a few client posts show the new image links, the r2.dev URL can be turned off.

## 5. Tell the people who use the old address
- Tech sign-in links already emailed point at the old app address. Send new ones from Team, Devices and
  access, or keep the old Laravel Cloud address working too (it does unless you remove it).
- The phone app's API base is `https://piu-jobcapture.com/capture/api`.

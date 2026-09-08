# HIMS Production TLS Runbook (Nginx)

## Target
Nginx terminates TLS on 443 → `proxy_pass http://127.0.0.1:8000` (Laravel).
MySQL stays on localhost / private net. HSTS **without `preload`**.

## 1. DNS + certs
```bash
certbot --nginx -d his.hospital.example
# renews via systemd timer; test with: certbot renew --dry-run
```

## 2. Nginx
```bash
cp docs/deploy/nginx-hims.conf /etc/nginx/sites-available/hims
ln -s /etc/nginx/sites-available/hims /etc/nginx/sites-enabled/hims
nginx -t && systemctl reload nginx
```

## 3. Laravel env (production)
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://his.hospital.example
SESSION_SECURE_COOKIE=true
SESSION_ENCRYPT=true
SESSION_SAME_SITE=lax
SANCTUM_STATEFUL_DOMAINS=his.hospital.example
LOG_LEVEL=warning
DB_USERNAME=hims_app
DB_PASSWORD=<vaulted>
BACKUP_ENCRYPTION_KEY=base64:<vaulted-32B>
```
Boot fails closed if `APP_ENV=production` with `DB_USERNAME=root`
(`AppServiceProvider`). `URL::forceScheme('https')` is automatic in prod.

## 4. Verify
```bash
curl -sI http://his.hospital.example | grep -i location   # → https 301
curl -sI https://his.hospital.example | grep -i strict    # max-age=31536000; includeSubDomains (no preload)
curl -sI https://his.hospital.example | grep -i set-cookie # Secure; HttpOnly; SameSite=Lax
php artisan config:show session | grep -i secure
```

## 5. Notes
- HSTS `preload` intentionally off. Enable only after one stable
  release on the canonical domain, then submit to hstspreload.org.
- CSP stays Report-Only until inline handlers move to external JS.
- Local dev stays `http + SESSION_SECURE_COOKIE=false`.

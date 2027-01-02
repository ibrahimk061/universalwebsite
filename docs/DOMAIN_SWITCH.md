# Switching the store to its real domain (going live)

Staging runs on `bandeva.com` (store) and `api.bandeva.com` (API + admin) with `SITE_INDEXABLE=false`.
This is the list for moving to the real domain, called `shop.example` below (store on
`shop.example`, API + admin on `api.shop.example`). Work top to bottom and tick each line.
Take a backup first (DEPLOY_CPANEL.md §7).

## 1. A few days before

- [ ] Domain bought; cPanel → **Domains**: add `shop.example` and `api.shop.example`
      (document roots: the Node app for the store, `store/api/public` for the API), or point
      the DNS to the server if the domain is registered elsewhere.
- [ ] DNS has propagated (both names open something), and **SSL/TLS Status → Run AutoSSL**
      shows valid certificates for both.
- [ ] Email: if the store sends mail from `@shop.example`, add the SPF, DKIM (cPanel →
      **Email Deliverability**) and DMARC records, then send a test from
      Integrations → Email messages.
- [ ] Real content is in: products with real photos and prices, delivery zones and charges,
      policy pages (delivery, returns, privacy, terms) written by the owner, contact details,
      homepage sections, and the homepage title/description (Appearance → Design).
- [ ] Demo products hidden: cron one-shot
      `cd ~/store/api && /opt/alt/php83/usr/bin/php artisan store:demo-catalog --remove > ~/store/out-demo.txt 2>&1`
      (archives only `DEMO-` products).

## 2. Switch day

1. **API `.env`** (`~/store/api/.env`):
   - `APP_URL=https://api.shop.example`
   - `STOREFRONT_URL=https://shop.example`
   - `STOREFRONT_REVALIDATE_URL=https://shop.example/api/revalidate/`
   - `MAIL_FROM_ADDRESS` on the new domain, if it changes
   - Keep `APP_KEY` and `STOREFRONT_SECRET` exactly as they are.
2. Run the update cron one-shot (DEPLOY_CPANEL.md §6) so the new settings are cached.
3. **New release build** (GitHub → Actions → Release build) with
   `site_url=https://shop.example`, `api_base_url=https://api.shop.example/api/v1`,
   `store_name=Mishtuki`, `site_indexable=true`. The store's pages are built with these values, so
   changing only the Node app settings is not enough.
4. **Node app** (Setup Node.js App): Application URL `shop.example`; environment variables
   `SITE_URL`, `API_BASE_URL` and `SITE_INDEXABLE=true`; then install the new storefront zip
   (DEPLOY_CPANEL.md §6 step 3).
5. **Old domain**: redirect `bandeva.com` and `api.bandeva.com` to the new ones with a 301
   (cPanel → Domains → Redirects, "Permanent (301)", "Wild Card Redirect" ticked), or keep
   them as a separate noindex staging copy with its own database. Don't leave two indexable copies.

## 3. Outside services to update

- [ ] **bKash / Nagad**: switch Integrations → Payment gateways to **Live** only after a sandbox
      test payment worked. If the merchant panel or your account manager has a callback/website
      URL on file, change it to `https://api.shop.example/api/v1/payments/bkash/callback`
      (and `/nagad/callback`).
- [ ] **Couriers**: in the Steadfast, Pathao and Carrybee merchant panels, change the webhook URL
      to `https://api.shop.example/api/v1/webhooks/couriers/<steadfast|pathao|carrybee>`.
- [ ] **Google Search Console**: add `https://shop.example/` as a property (verification code in
      Appearance → Customise), submit `https://shop.example/sitemap.xml`.
- [ ] **GA4 / GTM / Meta Pixel**: update the GA4 web stream URL; verify the new domain in Meta
      Business settings (code in Appearance → Customise). IDs in Integrations stay the same.
- [ ] Social profiles, Google Business Profile, printed material: new link.

## 4. Checks right after

- [ ] `https://shop.example/robots.txt` **allows** crawling and lists the sitemap; cart,
      checkout, account, search and order pages are still blocked.
- [ ] A product page's HTML has `<link rel="canonical" href="https://shop.example/...">` and
      no `noindex`.
- [ ] Admin `https://api.shop.example/admin` signs in (with 2FA); Appearance → Publish updates
      the store within seconds (proves revalidation on the new domain).
- [ ] Place a COD test order, and a bKash/Nagad test order, then cancel them in the admin.
- [ ] Order emails/SMS links point to the new domain.
- [ ] Old `bandeva.com` links redirect to the same page on the new domain.
- [ ] Daily backup cron still runs (the path didn't change, but check the next file appears).

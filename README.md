# Shop Subscription

Subscription payment page for shops. A shop pays GHS 150 a month by MoMo through the Hubtel Recurring Invoice API.

1. The shop fills in the form. Hubtel sends an OTP by SMS.
2. The shop enters the OTP and approves the prompt on their phone.
3. Hubtel calls our callback URL. Only that makes the subscription active.
4. Hubtel charges the shop every month and calls the same URL each time.

The list of subscribers is at `/admin`. Filter it by status, sign-up date or search, then export the result to Excel (CSV).

## Before going live

Ask Hubtel to:

- enable **Recurring Invoice** on your merchant account
- **whitelist the server's outgoing IP address**. Until then every request fails with 403 or a timeout. OrangeHost support can tell you the IP.

## Settings (.env)

| Name | Value |
|---|---|
| `APP_NAME` | Name shown in the logo, page titles and Hubtel payment description |
| `HUBTEL_POS_SALES_ID` | POS Sales ID of your merchant account |
| `HUBTEL_API_ID`, `HUBTEL_API_KEY` | API credentials of the same account |
| `APP_URL` | The address of this site, for example `https://pay.example.com`. The callback URL is built from it |
| `SUBSCRIPTION_PRICE` | Applies to new subscriptions only |
| `ADMIN_PASSWORD` | Password for `/admin` |

## Deploy to OrangeHost (cPanel)

1. Upload the project to a folder outside `public_html`, for example `~/shop-subscription`. Include `vendor/` if the server has no Composer. Do not upload your local `.env` or `database/database.sqlite`.
2. Create your subdomain (for example `pay.example.com`) with document root `shop-subscription/public`. Set PHP to 8.3 or newer with `pdo_mysql`, `mbstring` and `curl`. Turn on SSL.
3. Create a MySQL database and user.
4. Copy `.env.example` to `.env` and fill it in.
5. In cPanel > Terminal, inside the project folder:

   ```
   composer install --no-dev --optimize-autoloader   # skip if you uploaded vendor/
   php artisan key:generate
   php artisan migrate --force
   php artisan config:cache
   ```

   Run `php artisan config:cache` again after every change to `.env`.
6. Subscribe with your own number, check that the shop becomes Active in `/admin`, then cancel it there.

If the domain uses Cloudflare, set the `pay` record to "DNS only", so bot protection cannot block Hubtel's callbacks.

## When something fails

Look in `storage/logs/`. Refused Hubtel requests are logged with the likely cause (wrong keys, or IP not whitelisted).

## Run locally

```
composer install
php artisan migrate
php artisan serve
php artisan test
```

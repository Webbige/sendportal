# Website signup form (WordPress)

SendPortal cannot install a WordPress shortcode. Paste the HTML snippet for the current workspace into a **Custom HTML** block (administrator). The form is unstyled so the site CSS can style `.sendportal-signup`. Visitors stay on the website; the script posts to SendPortal.

## Copy the snippet

In SendPortal: **Workspaces → Edit** for that workspace. Copy the textarea.

The hosted page at `/subscribe` still defaults to **Doppia Vu**. Other workspaces use their own snippet and signup token.

## Endpoint

`POST {APP_URL}/subscribe/embed`

Fields: `workspace` (required token), `email` (required), `first_name`, `last_name`, honeypot `company`.

Subscribers are added to that workspace’s **Websitebezoekers** tag (created if missing). No double opt-in. Suppressed addresses are not re-subscribed.

## Try locally

1. Herd on `cursor/website-visitors-subscribe-08ac`, `php artisan migrate`
2. Copy the snippet from Workspaces → Edit (Doppia Vu)
3. Save it as an HTML file, or paste into a local WordPress Custom HTML block
4. Submit an email — it should appear under Doppia Vu → Tags → Websitebezoekers
5. Cookies must use its own snippet from its own workspace edit page

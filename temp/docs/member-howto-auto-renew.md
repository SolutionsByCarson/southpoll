# Member how-to: turning on automatic renewal

Written 2026-12-09 for members (newsletter / Kathy). Checked against `templates/dashboard/manage-membership.php` and
`Payments\CheckoutService` (switching an active one-time membership to auto-renew = Stripe Checkout in subscription mode with
`trial_end` at the current end date, so no charge now; an ended membership gets "Pay & auto-renew yearly" and is charged now).
Only the farm owner (not managers) sees the renewal buttons.

---

**How to turn on automatic renewal**

1. Sign in at https://southpoll.com/members/login/ (use "Forgot your password?" if you have never set one).
2. Open https://southpoll.com/members/manage-membership/ (also reachable from your dashboard at https://southpoll.com/members/dashboard/ → Manage membership).
3. Click **Set up automatic renewal**. You are taken to a secure Stripe page to enter your card.
4. Nothing is charged today. Your card is saved and the first renewal runs on your current end date, for the next full year.
5. Back on the site the page shows "Automatic renewal is on" with the renewal date. You get a receipt by e-mail each year.

Good to know:

- Only the farm owner's login can turn renewal on or off, or update the card. Managers cannot.
- To change the card or see invoices later, use **Update card / view Stripe invoices** on the same page.
- To stop, click **Turn off auto-renew** there. You keep full access until your end date and nothing more is charged.
- If your membership has already ended, the button reads **Pay & auto-renew yearly** instead and charges the year now.
- Questions: https://southpoll.com/members/help/ or the feedback button at the bottom of any page.

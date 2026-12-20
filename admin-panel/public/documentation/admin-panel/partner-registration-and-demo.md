# Partner Registration and Live Demo

## Become a partner (stores and drivers)

Your installation has a public registration page at **`https://your-admin-domain/partner/register`** (the sign-in page links to it as "Register as a partner"). Anyone can apply as a **store** or as a **delivery / ride partner**; the application waits in **Admin Panel → Partners & Stores → Partner Applications** until you approve it.

![Partner registration](../images/new/partner-register-choose.png)

### What applicants see

- **Store partner** — four steps: what they sell (the services you have switched on), store details, location and opening hours (pin the store on the map; the delivery zone is matched automatically), contact person and documents (FSSAI licence is required only for food stores), then payout details and the terms.

![Store application](../images/new/partner-register-store.png)

- **Delivery and ride partner** — five steps. They choose **Food & Quick Delivery** or **Cab & Parcel** first; the vehicle list then shows only the vehicle classes that fit, and the documents step asks exactly what the chosen vehicle needs (including numbers and expiry dates), as you set up under [Ride & Parcel](ride-and-service-panels.md).

![Driver application](../images/new/partner-register-driver.png)

The page matches your branding, works on phones, and checks each field as the applicant goes. Links such as `/partner/register?type=restaurant` or `?type=driver` open straight into one form.

### What you do

1. Open **Partner Applications**; new applications show as pending.
2. Open one to read the details and view the uploaded documents (they are stored privately and shown only here).
3. **Approve** to create the store or driver account (and, for a driver, the vehicle with its documents already attached), or **Reject** with a note.

The applicant signs in with their mobile number (OTP) or uses **Forgot password** with their email after approval. Applications from the web go through exactly the same checks as applications from the mobile apps.

## Live demo sign-in (optional, off by default)

If you want a public preview site, you can show **view-only demo accounts** on the sign-in page. A visitor clicks one button and explores the Admin or a store panel; they cannot change anything, and payment keys and other secrets are hidden. A notice at the top of every page says it is a demo.

![Sign-in with demo buttons](../images/new/admin-login-demo.png)

To use it, run the demo seeder **once**, on the preview site only:

```bash
php artisan db:seed --class=DemoCredentialSeeder
```

This creates a demo admin, a demo restaurant seller and a demo grocery seller (all flagged as demo accounts) and turns on the sign-in buttons. Because these accounts have a well-known password, **never run it on a real store**. A normal installation never creates them, and the buttons stay hidden.

You can also set `DEMO_MODE=true` in `.env` to make the whole site read-only for everyone (useful for a screenshot or sandbox environment).

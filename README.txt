TPay Payment Provider for XenForo 2
=====================================

Accept UPI, QR, and cryptocurrency payments for paid upgrades and purchases in XenForo 2 (`https://api.21t.cc/payment-form`).

REQUIREMENTS
------------
- XenForo 2.1+ / 2.2+
- PHP 7.2+

INSTALLATION
------------
1. Upload the contents of the `upload/` folder into your XenForo root directory (so the add-on lives at `src/addons/tpay/CryptoPayments/`).
2. Log in to your XenForo Admin Control Panel -> **Add-ons**.
3. Locate **[n] TPay Integration** and click **Install**.

GET YOUR API CREDENTIALS
------------------------
Obtain your **API Key (Merchant Key ID)** and **Webhook / IPN Secret** from:
https://21t.cc/payment-gateway/apis/apikey

CONFIGURATION
-------------
1. Go to XenForo Admin -> **Setup -> Payment profiles -> Add payment profile**.
2. Select the **TPay** payment provider.
3. Enter:
   - **API key** — Your Tpay Merchant Key ID from https://21t.cc/payment-gateway/apis/apikey
   - **Webhook secret** — Your IPN / Webhook Secret from https://21t.cc/payment-gateway/apis/apikey
4. Save the payment profile and assign it to your User Upgrades or purchasables.

SUPPORT
-------
Visit https://support.21t.cc or https://21t.cc for integration help and support.

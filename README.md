# Simple Email OTP for WordPress

**Contributors:** T3 Chat  
**Requires at least:** WordPress 6.0  
**Requires PHP:** 8.2+  
**Tested up to:** WordPress 6.7  
**Stable tag:** 1.0.0  
**License:** GPLv2 or later  

## Description

Simple Email OTP acts as a lightweight, developer-friendly Two-Factor Authentication (2FA) layer for WordPress. 

Unlike bloat-heavy security plugins, this plugin focuses strictly on the authentication flow. It intercepts the standard WordPress login process **after** username/password validation but **before** the authentication cookie is set.

### Key Features

*   **Strict Authentication Flow:** Hooks into `authenticate` at priority **30** (Standard WP validation happens at priority 20).
*   **Secure OTP Storage:** OTPs are hashed using `wp_hash_password` before being stored in the database. Even with read-access to the `wp_options` table, the raw OTP cannot be retrieved.
*   **AJAX Resend & Rate Limiting:** Built-in countdown timer to prevent email spamming. Default wait time is 5 minutes (configurable).
*   **Transient Management:** Uses WordPress Transients for automatic expiration of OTPs (10 minutes) and rate limiting.
*   **Modern PHP:** Written using PHP 8+ features including strict typing and typed properties.

## Installation

1.  Create a folder named `simple-email-otp` in your `wp-content/plugins/` directory.
2.  Upload the plugin files (see File Structure below).
3.  Activate the plugin through the 'Plugins' menu in WordPress.
4.  Attempt to log out and log back in to test the OTP flow.

## File Structure

```text
simple-email-otp/
├── simple-email-otp.php       # Bootstrap file
├── includes/
│   └── class-otp-auth.php     # Main Logic (OOP)
└── assets/
    ├── otp-script.js          # AJAX Resend & Timer Logic
    └── otp-style.css          # (Optional) Styles
```

## Configuration & Hooks

This plugin is designed to be extensible via WordPress filters.

### Changing the Resend Wait Time
By default, users must wait **5 minutes** (300 seconds) before requesting a new OTP. You can adjust this globally using the `seo_otp_resend_interval` filter in your theme's `functions.php` or a mu-plugin.

**Example: Change wait time to 60 seconds**

```php
add_filter('seo_otp_resend_interval', function($seconds) {
    return 60; 
});
```

## Technical Architecture

### Authentication Interception
The plugin leverages the WordPress pluggable authentication architecture:

1.  **Priority 20:** WordPress core (`wp_authenticate_username_password`) validates the username and password. If this fails, it returns a `WP_Error`, and our plugin immediately returns that error (fail-fast).
2.  **Priority 30:** `SimpleEmailOTP\OTP_Auth::intercept_authentication` runs.
    *   If the user credentials are valid (`$user` is a `WP_User` object), the plugin checks for the presence of `$_POST['seo_otp_code']`.
    *   **Scenario A (First Attempt):** No OTP code is present. The plugin generates a random 6-digit int, hashes it, mails it, and renders the OTP input form. **Execution is halted** (`exit`) to prevent WordPress from setting the login cookie.
    *   **Scenario B (Verification):** The OTP code is present. The plugin compares the input against the hashed transient. If valid, it returns the `$user` object, allowing WordPress to complete the login.

### Security Measures

*   **Nonces:** AJAX requests for resending emails are protected by `wp_create_nonce` / `check_ajax_referer`.
*   **Hashing:** OTPs are never stored in plain text.
*   **Hidden Fields:** The OTP form preserves the original `log` (username) and `pwd` (password) in hidden fields to replay the authentication request upon success. *SSL/HTTPS is strictly recommended.*

## Troubleshooting

**Emails not arriving?**
This plugin uses the standard `wp_mail()` function. Ensure your server is configured to send PHP mail, or install an SMTP plugin (e.g., WP Mail SMTP) to route emails through a transactional provider (SendGrid, Mailgun, etc).

**AJAX Error on Resend?**
Check the browser console. If you see a 400 or 403 error, it is likely a nonce verification failure. Clear your browser cache.

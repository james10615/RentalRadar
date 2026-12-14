<?php
// config.php - the settings you are most likely to change. Edit and save; no other file needs touching.

define('APP_NAME', 'RentalRadar');
define('APP_TIMEZONE', 'Africa/Nairobi');
define('APP_URL', '');                  // e.g. 'https://rentals.example.com' - used in emailed links. Blank = detect automatically.

// ---- Rent and tax defaults -------------------------------------------------------------
// Default tax rate (%) pre-filled on payment forms; you can still change it per payment.
// 7.5 is the Kenya residential Monthly Rental Income rate at the time of writing - confirm with KRA or your accountant.
define('ADMIN_SETUP_TOKEN', '');         // set to a long random secret to enable first-admin registration
define('APP_DEBUG', false);
define('DEFAULT_TAX_RATE', 7.5);
define('DEFAULT_LEASE_MONTHS', 12);     // pre-filled lease length on the Rent Out form (0 = open-ended)

// ---- Lists and alerts ------------------------------------------------------------------
define('PER_PAGE', 15);                 // rows per page in long lists
define('LEASE_EXPIRY_ALERT_DAYS', 60);  // "lease expiring soon" window

// ---- Reminders (see reminders.php) -----------------------------------------------------
define('REMINDER_DAYS_BEFORE', 3);      // remind tenants this many days before rent is due
define('REMINDER_COOLDOWN_DAYS', 3);    // do not send the same kind of reminder again within this many days

// SMS through Africa's Talking (https://africastalking.com). Leave AT_API_KEY blank to switch SMS off.
define('AT_USERNAME', '');              // use 'sandbox' while testing
define('AT_API_KEY', '');
define('AT_SENDER_ID', '');             // optional approved sender id
define('AT_SANDBOX', true);             // true = sandbox endpoint, false = live

// Email reminders use PHP mail(), which needs a mail server configured (it usually is not on XAMPP).
define('EMAIL_REMINDERS', false);
define('MAIL_FROM', 'no-reply@example.com');

// ---- Security --------------------------------------------------------------------------
define('MAX_LOGIN_ATTEMPTS', 5);        // failed logins allowed ...
define('LOGIN_LOCK_MINUTES', 15);       // ... within this many minutes before login is blocked
define('SESSION_IDLE_MINUTES', 60);     // log out after this much inactivity
// Development convenience: show the password-reset link on screen (only for requests from this computer)
// because XAMPP cannot send email. Set to false on a real server.
define('SHOW_RESET_LINK_ON_SCREEN', true);

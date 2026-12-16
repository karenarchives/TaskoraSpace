# Registration OTP setup

The login screen links to a separate registration form. After the user enters account details, a verified email address or WhatsApp number, and initial reminder preferences, **Daftar** sends a six-digit OTP and redirects to a dedicated verification screen. The pending registration data is stored server-side in the session; the password is retained there only as its existing salted hash, and no account is created until OTP verification succeeds. The verification screen has a return-to-registration link and a resend action subject to the same recipient/IP rate limits. The OTP expires after 10 minutes, is single-use, and is stored only as a keyed hash. Requests are limited to one per recipient per minute, three per recipient per hour, and ten per IP per hour; verification allows five attempts.

That email or phone number is the new account's login identifier. NIM is optional for new registrations; existing NIM logins remain supported, and group member lookup accepts NIM, email, or phone. On successful verification the account is created, then the user is redirected to the sign-in screen; login itself does not require OTP.

Registration also lets the user choose the initial class reminder lead time, task deadline reminders, critical reminder window, absence threshold, and whether reminders start enabled. Existing sign-in and administrator bootstrap remain separate from OTP; existing users are not forced to verify again.

The authenticated **Pengingat** menu previews WhatsApp and email/Gmail-formatted reminder text and can open the existing Taskora AI assistant with a channel-specific prompt. The preview is local-only. A separate, explicit WhatsApp test-send form sends one real message through Fonnte only after the user enters a destination and confirms permission. This does not schedule reminders or connect the AI assistant to WhatsApp/Gmail inboxes.

## Environment

Set these variables for the PHP/Apache process and restart Apache. `.env.example` is a reference file; PHP does not load it automatically. `config.php` is a local, ignored example and reads the environment; keep real credentials out of tracked files.

- `OTP_PEPPER`: stable random secret of at least 32 bytes. Generate one with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`. Changing it invalidates pending OTPs.
- `FONNTE_TOKEN`: Fonnte API token. It is used for registration OTP and the explicit WhatsApp test-send action; it is read from the PHP environment and is never included in the project archive.
- Email uses SMTP variables: `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION` (`tls`, `ssl`, or `none`), `SMTP_FROM`, `SMTP_FROM_NAME`; set both `SMTP_USER` and `SMTP_PASS` when authentication is required.
- Database and existing optional keys use `DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`, `DB_PORT`, `ADMIN_SETUP_KEY`, and `GEMINI_API_KEY`.

If Fonnte or SMTP is not configured, OTP requests return an unavailable status rather than claiming delivery. The WhatsApp test-send action also requires a valid Fonnte token and `OTP_PEPPER`; it is limited to one send per minute, three per destination per hour, five per account per hour, and ten per IP per hour. Database startup migrations add contact/OTP/test-throttle tables and make the existing NIM column nullable without changing current values; `mysql_schema.sql` includes these for fresh installs.

The Fonnte credential previously pasted in chat must be revoked and rotated before deployment. Do not reuse or place it in source control.

## Taskora innovation features

The authenticated **Ruang inovasi** page adds Time Capsule, Semester Replay, Deadline Radar, Focus Shield, Academic Weather, Decision Assistant, Smart Buffer, Personal Knowledge Vault, Campus Mode, and Recovery Planner. These features reuse the account's existing tasks, calendar, attendance, focus sessions, and notes. Empty source data is shown as an empty state; no sample academic records are inserted.

The app creates the `inovasi_pengaturan`, `kapsul_waktu`, and `usulan_pemulihan` tables with idempotent `CREATE TABLE IF NOT EXISTS` migrations at startup. Existing records are left unchanged. Fresh installations can also create the tables from the updated `mysql_schema.sql`. Back up the database before deploying; no new API keys, mail settings, or third-party dependencies are required.

Time Capsules are scoped to their owner's account and stay unreadable until their chosen opening time. Focus Shield is a reversible, browser-local display preference. Campus Mode is enabled manually and does not request or track device location. Smart Buffer displays an earlier personal target without modifying the saved assignment deadline. Recovery Planner first saves a proposal; the deadline is changed only after the owner confirms the proposal, and the original deadline is checked again before applying it.

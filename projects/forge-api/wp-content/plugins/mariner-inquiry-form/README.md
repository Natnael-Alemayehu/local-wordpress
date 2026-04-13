# Mariner Stone & Tile — Project Inquiry Form Plugin

A secure WordPress plugin that renders a "Project Inquiry" form with full
server-side XSS protection and SQL injection prevention.

---

## Installation

1. Copy the `mariner-inquiry-form` folder into your WordPress plugins directory:
   ```
   /wp-content/plugins/mariner-inquiry-form/
   ```

2. Log in to your WordPress admin dashboard.

3. Go to **Plugins → Installed Plugins**.

4. Find **Mariner Stone & Tile — Project Inquiry Form** and click **Activate**.

5. The plugin automatically creates a `wp_mariner_inquiries` database table
   on activation to store submissions.

---

## Displaying the Form

Add this shortcode to any WordPress page or post:

```
[mariner_inquiry_form]
```

To create a dedicated inquiry page:
1. Go to **Pages → Add New**
2. Give it a title like "Project Inquiry"
3. Add the shortcode `[mariner_inquiry_form]` to the body
4. Publish the page

---

## Viewing Submissions

All submissions are visible in the WordPress admin dashboard under the
**"Project Inquiries"** menu item in the left sidebar.

---

## Security Functions Used

### `wp_nonce_field()` / `wp_verify_nonce()`
Generates and verifies a one-time security token embedded in the form.
Prevents Cross-Site Request Forgery (CSRF) attacks — where a malicious
external site tricks a logged-in user into submitting a forged request.

### `sanitize_text_field()`
Used on the Client Name field. Strips all HTML tags, removes extra
whitespace, and decodes encoded characters. Ensures only clean plain
text is stored for single-line inputs.

### `sanitize_key()`
Used on the Project Type dropdown value. Strips everything except
lowercase letters, numbers, dashes, and underscores.

### Whitelist validation on dropdown
After sanitizing the dropdown value, we check it against a known list
of valid options (`tile`, `flooring`, `cabinets`). If the submitted
value isn't in that list, the request is rejected entirely. This
prevents manipulation of the dropdown via browser dev tools or direct
HTTP requests.

### `wp_kses()`
Used on the Project Details textarea. "Kses Strips Evil Scripts."
Accepts a whitelist of allowed HTML tags — we pass an empty array `[]`
meaning NO HTML is permitted. A payload like:
  `<script>alert('XSS')</script>`
becomes:
  `alert('XSS')`
The tags are stripped, leaving only harmless text content.

### `sanitize_textarea_field()`
Applied after `wp_kses()` for a second pass on the textarea. Handles
multi-line whitespace normalization and encoded character cleanup.

### `$wpdb->insert()` with format specifiers
WordPress's database abstraction layer automatically escapes all values
passed to `insert()`. The `%s` format specifiers tell WordPress to
treat each value as a string. This prevents SQL injection entirely —
no raw SQL string concatenation is used anywhere.

### `esc_html()`
Applied to every piece of data when rendering output — both in the
success/error messages and in the admin submissions table. Converts
`<`, `>`, `&`, `"`, and `'` into their HTML entities so they display
as visible text and cannot be interpreted as HTML or executed as
scripts. This is the final safety net — even if unexpected data somehow
reached the database, it cannot execute in the browser.

---

## XSS Test Payload

To verify the protection works, submit the form with this value in the
Project Details field:

```
<script>alert('XSS')</script>
```

Expected result: the admin submissions table displays the text
`alert('XSS')` as plain text — the script tags are stripped entirely.
The alert dialog never executes.

---

## File Structure

```
mariner-inquiry-form/
├── mariner-inquiry-form.php   — entire plugin
└── README.md                  — this file
```

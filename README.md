# WooCommerce Available From (Release Date Plugin)

**Version:** 1.2.1  
**Requires:** WordPress 6.0+ / WooCommerce 7.0+  
**License:** GPL-2.0-or-later  
**Author:** Matthew Blum

---

### What it does

This plugin lets you **schedule product availability** in WooCommerce.

- Adds an **“Available from”** date/time field to every product and variation.  
- Automatically **hides the Add to Cart** button until that time.  
- Displays a clear **“Available on…”** message with a **live countdown timer**.  
- Auto-refreshes when the countdown reaches zero so purchases become available immediately.

It’s perfect for pre-launch campaigns, product drops, and digital releases.

---

### Features

- Works for both **simple** and **variable** products  
- Shows the release message on product pages *and* disables purchase everywhere  
- Handles direct add-to-cart links and AJAX requests safely  
- Timer respects your **site timezone** (`Settings → General`)  
- No dependencies, minimal inline CSS/JS  
- Easy to style with your theme’s colors  

---

###  Installation

1. Copy the folder `wc-available-from` to `wp-content/plugins/`.
2. Activate **WooCommerce Available From (release date)** in **Plugins → Installed Plugins**.
3. Edit any WooCommerce product:
   - Open the **General** tab (simple products) or each **Variation**.
   - Enter a date and time in the field **“Available from (YYYY-MM-DD HH:MM)”**.  
     Example:  
     ```
     2025-11-08 12:00
     ```
4. Update the product.

Before that moment:
- Add-to-cart is disabled.
- A visible message and countdown timer appear on the product page.

At the scheduled time:
- The timer reaches zero.
- The page refreshes automatically.
- The Add-to-cart button appears.

---

### Example

**Available on November 8, 2025 12:00 pm**  
`21d 18:02:34`

---

###  Styling

You can override the default styles by adding CSS to your theme or customizer.  
Key classes:

```css
.wcvf-note { }       /* The message box container */
.wcvf-timer { }      /* The live countdown text */
.wcvf-release-note { } /* The wrapper for simple products */

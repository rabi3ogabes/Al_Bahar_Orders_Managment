# Website icon (super admin)

Dashboard → Organization → **Website icon** (`/admin/site-icon`). Only a super admin sees and opens it; a company-wide Admin cannot.

| Where | File made from the upload |
|---|---|
| Browser tab (store and dashboard) | `favicon-32.png`, `icon-192.png` |
| Store added to a phone's home screen | `apple-touch-icon.png` (180), `icon-192/512.png`, `icon-maskable-192/512.png` |
| Round mark in the dashboard, driver console, partner pages, message previews | `mark-128.png` |
| Search engines (`Organization.logo`) | `icon-512.png` |

- **Ready-made designs:** ten (sun over the waves, dhow, shopping bag, pearl, home by the sea, sofa, dallah, anchor, letter ب, wave) next to the original; one tap puts a design in use. Files: `backend/public/brand/icon-presets/`, list: `SiteIconService::PRESETS`.
- Own picture: square PNG, JPG or WebP, 512–4096 px, up to 4 MB. SVG is refused (it can carry script). Every file is redrawn on the server.
- Files go to `site-icon/<version>/` on the media disk. A new upload is a new address, so browsers fetch it at once. The icon in use and the one before it are kept.
- The setting is `branding.site_icon`; every change is in the audit log. Choosing "Original" clears it, and the site is served exactly as built.
- While an icon is chosen the store's manifest is `/site.webmanifest` (same `id`, so an installed store stays the same app).

## Not changed from here

- **The Android and iPhone app icons.** They are inside the app build: a new icon needs a new release in Google Play and the App Store. Letting the server switch
  between a few icons packed into the app beforehand is possible (Android activity aliases, iOS alternate icons), but not with a new uploaded picture; iOS also tells
  the user about the change, and some Android launchers drop the shortcut. Not built.
- The Flutter web app at `/mobile-web/` (its icon is built in) and a direct request for `/favicon.ico`.
- The logo inside the store's header: Appearance → theme logo.
- A store already on a home screen may keep its old icon until it is added again.

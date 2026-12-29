# Qatar blue plate on delivery addresses

Every building in Qatar has a blue plate with three numbers: **zone** (1–99), **street** (1–999) and **building** (1–9999). Customers now enter those three numbers in small number boxes that look like the plate. A unit or floor is optional. The map pin and the free-text fields (area, landmark, instructions) stay as they are.

The plate is shown as one clear line wherever someone has to find the door: "Zone 45 · Street 820 · Building 12".

The feature is **always on**; there is no setting. The plate is optional for the API. The web store asks for it because that form has no map pin. The app keeps it optional because a map pin is enough.

## Fields and rules

The fields are the same as before, on `user_addresses` and in an order's `address_snapshot`:

| Field | Rule | Saved as |
|---|---|---|
| `zone_number` | digits only, 1–99 | `"45"` |
| `street_number` | digits only, 1–999 | `"820"` |
| `building_number` | digits only, 1–9999 | `"12"` |
| `unit_number` | optional, short text, max 16 characters (flat or floor) | trimmed |

**Before the rules are checked**, the input is cleaned on the server, in the web store and in the app:

- Arabic-Indic (`٠١٢…`) and Persian (`۰۱۲…`) digits become `0-9`.
- Spaces go.
- Leading zeros go.
- So `"٠٤٥"` becomes `"45"`.

**Required or not:**

- `zone_number` is required only when there is no map pin (`latitude`) and no `delivery_zone_id`.
- `street_number` and `building_number` are required once a zone is given.
- An address with only a pin is still valid and has no plate.

**Delivery zone lookup:** the existing delivery-zone lookup (`DeliveryZoneResolver` via `QuoteService`) already matches `zone_number` against each delivery zone's zone numbers. Clean numbers make that match reliable, so no new geocoder was built.

**One-time migration:** `2026_12_30_500100_normalise_blue_plate_numbers` cleans the numbers of **saved addresses** once (Arabic digits, leading zeros). Text that is not a number after cleaning is left exactly as it was. Orders and issued invoices are never touched.

## Payload: `blue_plate`

Wherever an address is returned it now also carries `blue_plate`:

```json
"blue_plate": {
  "zone": "45",
  "street": "820",
  "building": "12",
  "unit": "3",
  "text": "Zone 45 · Street 820 · Building 12 · Unit 3"
}
```

- `blue_plate` is `null` when the address has no plate (a pin-only address, or pickup).
- `text` is in the request's language. Arabic: `منطقة 45 · شارع 820 · مبنى 12 · وحدة 3`.
- The loose fields (`zone_number`, …) are still sent as before, so older apps keep working.

| Endpoint | Where |
|---|---|
| `GET/POST/PUT/PATCH /api/v1/me/addresses` | each address |
| `GET /api/v1/orders/{id}` and the other customer order answers (checkout, substitutions, slot offers) | `address.blue_plate` (from the snapshot taken at checkout) |
| `GET /api/v1/admin/orders/{id}` (staff app) | `address.blue_plate` |
| `GET /api/v1/admin/dispatch/queue` (branch staff app) | `address.blue_plate` |
| `GET /api/v1/admin/dispatch/driver/jobs` and `/jobs/{delivery}` (driver app) | `address.blue_plate`. It is hidden with the other door details on an old, finished job (`redacted`). |
| `GET /api/v1/admin/me/deliveries` | `fulfillment.order.address_snapshot.blue_plate` |

Errors are the usual `422 validation_failed`, with a field message in the request's language:

| Field | EN | AR |
|---|---|---|
| `zone_number` | The zone is a number from 1 to 99. | رقم المنطقة من 1 إلى 99. |
| `street_number` | The street is a number from 1 to 999. | رقم الشارع من 1 إلى 999. |
| `building_number` | The building is a number from 1 to 9999. | رقم المبنى من 1 إلى 9999. |

## Where it shows

**Web store** (`storefront`):

- The address form has a "Blue plate" row: three number boxes on a blue plate, left to right in both languages.
  - Arabic digits are accepted.
  - The range is checked as the customer types.
  - The unit field is optional.
- The order page shows the plate as a blue line (`BluePlateLine`).

**Customer app:**

- The address form has the same plate row (`BluePlateFields`), optional next to the map pin.
  - Arabic digits are accepted.
  - The range is checked, and so is a plate that is only partly filled in.
- The order page shows the plate as a line.

**Dashboard:**

- The order page shows the plate as a small blue plate above the rest of the address.
- So do the driver page and the address picker of the new-order (phone order) cart.

**Driver and branch staff apps:**

- A prominent blue banner "Zone 45 · Street 820 · Building 12" sits on the job and order details. The area follows under it.
- The driver's job cards keep their address line, which already starts with the zone, street and building.
- With no plate, the old address line stays.

**Invoice PDF:**

- **New invoices only.** The plate is frozen into the invoice snapshot when the invoice is created (`blue_plate`, English words).
- An invoice issued before keeps its old address line and is never rewritten.

## Permissions

Nothing new. The customer endpoints need the signed-in customer. Staff and driver endpoints keep their existing permissions (`orders.view`, `deliveries.view`, the driver role).

## Words (EN / AR)

| Key | EN | AR |
|---|---|---|
| Title | Blue plate | اللوحة الزرقاء |
| Zone / Street / Building / Unit (server, invoice) | Zone / Street / Building / Unit | منطقة / شارع / مبنى / وحدة |
| Store hint | Copy the three numbers from the blue plate on the building: zone, street and building. | انسخ الأرقام الثلاثة من اللوحة الزرقاء على المبنى: المنطقة والشارع والمبنى. |
| App, part of a plate | Enter all three numbers from the plate: zone, street and building. | أدخل أرقام اللوحة الثلاثة: المنطقة والشارع والمبنى. |
| Driver / staff apps | Zone 45 · Street 820 · Building 12 | المنطقة 45 · الشارع 820 · المبنى 12 |

## Tests

- `backend/tests/Feature/Commerce/BluePlateTest.php`:
  - validation and cleaning;
  - addresses without a plate;
  - the payloads for customer, staff and driver;
  - the invoice, new invoices only.
- `storefront/tests/blue-plate.test.mjs`
- `mobile/test/features/blue_plate_and_whatsapp_test.dart`
- `mobile/test/qa/customer_forms_test.dart`

# Admin guide · دليل الإدارة

> English first, Arabic below. The dashboard language switch (top bar) changes the whole interface, including direction.
> الإنجليزية أولاً ثم العربية. زر اللغة أعلى الشاشة يغيّر الواجهة بالكامل بما فيها الاتجاه.

---

## 1. Signing in & security
- Open `/admin`, sign in with your staff email/phone and password.
- **Two-factor authentication is mandatory.** On first sign-in you are taken to **Profile** to scan the QR code with an
  authenticator app (Google Authenticator, Microsoft Authenticator, 1Password…). Save the recovery codes somewhere safe —
  each works once.
- Lost your phone? Ask a super admin to reset your 2FA; you will enrol again at next sign-in.
- Every action you take is recorded in the **Audit log** with your name, time, IP and the before/after values.

## 2. Organization (super admin / admin)
| Task | Where | Notes |
|---|---|---|
| Add a branch | Organization › Branches › New | Address & map pin, opening hours, holidays, pickup slots, COD limits |
| Delivery zones & fees | Organization › Zones, then each branch › Zones | A zone can be served by several branches with different fees/priorities. Every delivery pays the zone fee, whatever the basket is worth (there is no minimum order, and cash on delivery costs nothing extra; the zone only has an optional **maximum order**); free delivery only comes from a coupon code (Marketing › Promotions). Add **delivery slots** (day, time window, capacity) per branch under Branches › Slots: once a branch has delivery slots, customers must pick one at checkout |
| Staff | Organization › Employees | **Add branch employee** for someone who works at one branch (not an admin): pick the branch, a temporary password and tick the features they may use (or tap a preset: Branch manager, Order desk, Cashier / pickup, Stock keeper, Delivery coordinator, Read only). They sign in on a tablet, computer or phone and choose their own password first; change their features later under *Features & branches*. See [BRANCH_EMPLOYEES.md](BRANCH_EMPLOYEES.md). Company-wide roles (finance, marketing) are separate and set under *Create a company-wide account* |
| Roles | Organization › Roles | Module × action matrix. System roles cannot be deleted; Super Admin is locked |
| Settings | Organization › Settings | Payment window, loyalty, auction defaults, contact details, the "Designed by" line and the **Intro screens** words (title and text of the three intro slides, Arabic and English, with a live preview; both under General & brand) of the customer app and the **Ask for an alternative phone number** switch (also under General & brand) and the **Let customers return orders** switch (Checkout & fees: off hides "Return order" in the app and the web store and refuses new requests). Secret values are write-only |
| App first page | Organization › App first page | The owner's own page in front of the app's intro: a picture with text, or a picture alone, with a live preview |

**Least privilege:** give each person only the roles they need, only in their branches. Nobody can grant permissions
they don't hold, or change their own roles or status.

## 3. Catalog & pricing
- **Products › New**: content in English and Arabic side by side, SEO, specs, dimensions, warranty, then **Variants**
  (colour/size combinations), **Media** (drag to order; set alt text in both languages) and **Pricing**.
- **Extra delivery fee for big items**: on the product, open **Specs & warranty** and find the **Delivery** card. Type the **Extra delivery fee (QAR)** (0 = none) and choose how it is charged: **For every unit** (each big box adds the fee: 3 boxes = 3 × the fee) or **Once, whatever the quantity** (the fee is added one time even when the customer buys many). Press *Save changes*. The fee is added to the delivery fee at checkout (delivery orders only, never pickup); several variants of one product count as one product; a free-delivery coupon waives it together with the zone fee. Customers see a small note on the product page and a line "Extra delivery fee for bulky items" in the totals and on the invoice. If a branch later removes the product from an order (Adjust items) its extra fee comes off too. The catalogue import/export has two optional columns for it: `extra_delivery_fee` and `extra_delivery_fee_mode` (`per_unit` or `per_line`).
- **Price precedence**: variant+branch → product+branch → variant → product. A branch can disable a product entirely;
  it is then never sold there. Every price change requires a reason and is kept in price history.
- **Imports**: download the template, fill it, upload; rows with errors are listed and downloadable — nothing partial is
  half-saved per row.

## 4. Inventory
- **Stock levels** shows on hand, reserved and available per branch; set min/max thresholds for low-stock alerts. An item with no minimum of its own counts as *low* when 3 or fewer are left (the shop-wide default, setting `inventory.low_stock_default`); the dashboard tile and the stock report use the same rule, and *out of stock* counts only items the branch has held before (an empty row for something never stocked there is not "out").
- **Adjustments** (damage, loss, found) need a second person to approve.
- **Transfers**: request → approve (reserves stock at source) → dispatch → receive (partial, damaged quantities) → complete.
- **Stocktaking**: start a count (whole branch or a category incl. sub-categories), scan or type counts, submit. A count with
  differences waits for a colleague who did not count it to approve or send it back (owners too); then the variances post.
  Sales during counting are handled automatically. See [STOCK_PLANNING_AND_STOCKTAKE.md](STOCK_PLANNING_AND_STOCKTAKE.md).
- **Stock planning** (Inventory › Stock planning): what to order today, days of stock, reorder points, customers waiting, one tap to a draft purchase order.
- **Purchase orders**: draft → approval → goods receipt (partial/rejected quantities, supplier invoice) → close.

## 5. Orders, pickup & delivery
- **Orders**: filter by status/branch/payment. An order may be split across branches — each fulfillment moves on its own
  (accepted → preparing → ready → dispatched/pickup ready …). Only valid next steps are offered.
- **Online (SADAD) orders** cannot be prepared until paid; unpaid ones expire after 30 minutes and stock is released.
- **Cancellations**: customer requests appear in the order; approve or reject with a reason. Refunds follow automatically
  as a refund request.
- **Missing items found while preparing (Adjust items)**: on an order that is *Accepted* or *Preparing*, branch staff (and you, with the right to edit orders for that branch) can reduce, replace or remove items. The order page shows **Item changes**: every revision with who, when, branch, reason, note, each line (before → after), the total before → after and the refund. The customer is told by notification (in-app + push, in their language), sees the change on the order page and gets a **revised invoice** (same number, *REVISED INVOICE · revision N*). The order total never goes up: a replacement costs at most what the original did; delivery and service fees stay; discount and tax follow the units that remain; redeemed loyalty points the smaller order cannot use go back to the customer.
- **Refunds for item changes**: when the order was paid online, the difference becomes a normal refund request (*Items changed by the branch*) under Finance › Refunds; a finance user other than the requester approves and processes it. Nothing is paid out automatically. Cash on delivery / pay at pickup: the amount to collect simply drops. If every item is removed the part (or the whole order) is cancelled with the usual refund.
- **Staff & driver apps — how to change a status** (Settings › Checkout & fees): *Buttons (one tap)* is the default; *Slide to confirm* asks staff and drivers to slide a handle, so a status cannot change by an accidental tap. It applies the next time an app opens or resumes.
- **Pickup**: scan the customer's QR pass (or type its code), check ID, hand over (partial handover is allowed), collect
  payment for pay-at-pickup.
- **Deliveries**: assign a driver or courier; drivers update status from their phone (`/admin/driver`) and record COD. A delivery is scheduled for the slot the customer chose. To **reschedule** a failed delivery pick a new date and one of the branch's free slots; the booking moves automatically (a full slot is never offered).
- **Abandoned orders** (Sales › Abandoned orders; the number on the menu is the carts idle for 30 minutes or more): a customer left items in the cart. Pick *Open* on a row (or the ⋯ menu for *Send reminder* / *Discard cart*) to see the cart beside the list. There you can change a quantity, remove an item (with *Undo*), *Add item* by name or SKU, and apply or remove a coupon code; the totals and the delivery fee are exactly what the customer would pay now. *Send reminder* sends the abandoned-cart message and only works for customers who agreed to marketing messages, within the most reminders per cart (2 by default, shared with the automatic reminders) and not within 24 hours of another message. *Place order for customer* opens the order cart at checkout with the same items (choose address, time and payment, then place it); the customer's cart is then closed. *Discard cart* stops the reminders (use *Undo* if it was a slip). Your changes never reset the customer's "idle" time and the customer is not told about them; if the customer comes back to the cart meanwhile you are told and nothing is saved. You need *view orders* to see and *create orders* to change; branch staff see the carts of their branch.
- **Automatic reminders for abandoned carts** (the card at the top of Sales › Abandoned orders): one big switch (it saves at once, with *Undo*) and **Reminder settings** in a side window. It ships **off**; the card says in one plain sentence what will happen when you switch it on, for example *"A reminder goes to customers whose cart has been idle for 1 hour, and again after 1 day, between 08:00 and 22:00 (Qatar time), up to 2 times."* In the window pick one of three ready-made schedules (*Gentle*: one reminder after 3 hours; *Balanced*, the default: after 1 hour and 1 day; *Persistent*: 1 hour, 1 day and 3 days) or set each reminder yourself, the most reminders per cart, quiet hours (default 22:00 to 08:00 Qatar time: a reminder that falls at night waits until the morning), how customers are reached (push, the app inbox, WhatsApp when it is set up), an optional recovery offer (a coupon such as free delivery) and the words of each reminder in English and Arabic with a live preview. It never reminds a customer who ordered, changed or emptied the cart, has not agreed to marketing messages, is over the limits, or when *Cart reminder* or *Campaign messages* is off in Notification controls. The card shows reminders sent, carts won back and revenue won back for the last 7 or 30 days, and each cart's window lists its reminders with the reason for any that did not go out. Anyone who can open the page sees it; only a company-wide *marketing.edit* role (admin, marketing manager) can change it. The *Send reminder* button on one cart counts in the same limit. See [ABANDONED_CART_REMINDERS.md](ABANDONED_CART_REMINDERS.md).

## 6. Finance
- **Payments**: every attempt with its SADAD reference. Flags: *amount mismatch* (held for review) and *late capture*
  (paid after the order expired — refund or re-instate manually; the order is never revived automatically).
- **Refunds**: one person requests, **a different person approves**; never more than was captured. While SADAD refund API
  is not enabled, refunds are made by bank transfer and the bank reference is recorded.
- **Cash** (three tabs):
  1. *Collections* — every COD / pay-at-pickup collection.
  2. *To hand in* — cash each driver or counter still holds. A branch manager or accountant **receives** it: count the cash together, enter the amount counted. The system compares it with what was collected. A difference needs a note and becomes a **variance**; nobody can receive their own cash.
  3. *Hand-ins & deposits* — every count with its variance. Finance **reviews** open variances (someone who neither handed over nor received the cash). Tick hand-ins and **bank the cash** with the bank reference; the *In branch drawer* figure drops accordingly.
  Receiving and banking need the `payments.edit` permission (branch managers and accountants); collectors only need `payments.create`.
- **Reconciliation**: compare with the SADAD settlement report; resolve each flagged line.

## 7. Auctions
Create an auction, add lots (product, starting price, reserve, increment), set anti-sniping (extension window, max
extensions), deposit and terms (EN/AR), then **Publish**. During a live auction the **auctioneer console** shows bids in
real time on server time. Winners have a payment deadline; unpaid winners are handled by the policy you chose
(offer to next bidder, relist, or none).
**Editing lots:** a lot that has not opened can be changed completely (prices, times, linked product) or deleted if it has no bids. A **live** lot can only change its title, description and image, plus the reserve price until the first bid. To give bidders more time use **Extend time** in the console (30 s – 24 h, with a reason); it never shortens a lot and is separate from anti-sniping. A published auction always keeps at least one lot.

## 8. Marketing, content & notifications
- **Deals** (Marketing › Deals): a countdown (`dd:hh:mm:ss`) and a special price on one product or many, with a limited quantity, limits per order and per customer account, and a widget you design (style, colours, words, live preview). Units that get a deal price are never discounted twice; staff-made orders and auctions get no deal prices. Full guide with three worked examples: [DEALS.md](DEALS.md). The app menu can show Deals (or Auctions) as a raised round **middle button** (Appearance › App footer).
- **Promotions/coupons**: date windows, usage limits per customer and total, stackable flag. Delivery always costs the zone fee (there is no "free above X" minimum); the only way to waive it is a **Free delivery** promotion with a coupon code, which always requires the code and combines with item discounts. *Applies to*: the **whole basket**, **selected categories** (sub-categories included) or **specific products** — search by name or SKU, or paste a list of product/variant SKUs (up to 200 products; use categories beyond that). Only the targeted lines are discounted, a fixed amount never exceeds their value, and a coupon whose products aren't in the basket tells the customer it isn't eligible. A branch restriction can be combined with any of these.
- **Campaigns**: only customers who gave marketing consent are targeted; schedule and preview before sending. *Send now* returns at once and the campaign is delivered in the background: the list shows *Sending* with how many customers are done and reached, and refreshes by itself. Two people (or the scheduler) can never send the same campaign twice, and no customer is messaged twice: if the sending is interrupted (for example by an update of the system) it resumes by itself after 30 minutes. It ends as *Sent*, or *Partly sent* when some customers' messages could not go out (the counts say how many), and the Audit log records `marketing.campaign_sent` for sends from the dashboard and from the scheduler.
- **Loyalty & referrals**: earning/redemption rules; manual point adjustments need a reason.
- **Reviews**: approve/reject; answer product questions.
- **Homepage builder** (Content › Homepage builder): the other home sections (categories, products, brands, offers, auctions): reorder, schedule, edit both languages, preview what the app receives.
- **Home banners** (Content › Home banners): the slide banners of the home page, in the app and the web store.
- **Page background** (Content › Page background): the calm picture behind every page of the web store and the customer app, its strength and the page colour. See *Page background* below.
- **Notification templates**: override any message per event, channel and language; use the variables shown.
- **Notification controls** (Content › Notification controls): switch any notification on or off, and each of its channels (push, in-app, SMS, WhatsApp, email and the live order card), for example *Order accepted* or *Order ready*. Every switch saves at once and has an **Undo**; **Reset to default** puts a row (or all of them, after a confirmation) back. Switching one off means customers stop hearing about that step (the order itself is unaffected, and a live-card step goes with its message). Sign-in codes can never be switched off, channels that are not set up yet are greyed out with a link, and customer journeys and the messages you send by hand are not switched here. Needs *notifications.view* to open and *notifications.edit* to change. See [NOTIFICATION_CONTROLS.md](NOTIFICATION_CONTROLS.md).
- **Messages to customers** (Customers › tick a customer or press the paper-plane on a row › *Send message*; history under Marketing › Customer messages): write the message in both languages and send it as a notification and/or WhatsApp. The window always says what really happened: *Sent to Hamad's phone*, *Saved in the app inbox only* (with the reason: notifications off on the phone, no phone registered, the customer switched push off, Google refused the push) or *Not sent* (with the rule). **If a message did not arrive**: read the amber note next to *Send* (missing text in one language, no marketing consent, or "messaged recently": press *Send anyway* for one customer; it is written to the audit log and allowed 3 times per customer per hour), then the result window, then the customer's *Messages* section. Step by step: [CUSTOMER_MESSAGES.md](CUSTOMER_MESSAGES.md) › *A message did not arrive*.

### Home banners: sliders and slides
The page is a map of the home page, top to bottom. Each **slider** (a row of pictures that slides across the page) is opened up to show its slides; the other home sections appear as thin grey rows so you can see exactly where each slider sits.
- **Add a slider** → choose **where it goes** (at the very top, after a section, or at the bottom), its **name** (only you see it), the **shape** of its pictures (16:9, 21:9, 3:1, 4:3 or 1:1), whether it **slides on its own** and how many seconds per picture (3–15), dots, titles over the pictures, rounded corners, an optional heading, and an optional schedule. A slider is shown only while it is Visible, inside its dates and has at least one live slide.
- **Move a slider** with the up and down arrows on its header: it jumps over one home section each time (an *Undo* appears for a few seconds). A slider at the very top of the page is the first thing customers see on the web store (above the hero) and in the app.
- **Add a slide** (button under the slides) opens a window beside the page: the **English picture** (required) and an **Arabic picture** (optional: without it Arabic customers see the English one), drag a picture onto the box or click it (JPG, PNG or WebP, up to 8 MB; the window shows the recommended size for the slider's shape and warns when a picture would be cropped or is too small). A **live preview** shows the slide as customers see it, in English or Arabic (right to left), light or dark.
- **Where the slide leads**: *No link* (the slide is not tappable: customers just see the picture), *Category* (pick from the real category tree), *Page* (a published page from Content › Pages), *Product* (search by name or code), *Brand*, *Auction*, *Web address* (must start with https://; other kinds of address are refused) or *Search text* (customers land on the search results). The window says in plain words what the slide opens. If the target is later deleted or hidden, the slide shows a red **Broken link** chip and customers see the picture without a link until you choose a new target.
- **Order the slides** with the arrows on each slide or by dragging its handle. **Hide/show**, **duplicate** (the copy is hidden until you publish it) and **delete** (with *Undo*; a deleted slide or slider can be restored for a week) are on each row. Slides can have a start and end date, and can be limited to the apps or the website. A slider holds up to 20 slides.
- **Preview** (play button on the slider) plays exactly what customers see now, on a phone, tablet or desktop width.
- **Other places** (below the map): banners for category pages and the auctions area, managed the same way (they have no slider settings). *Old banners not in any slider* are listed there too: edit one and choose where it shows.
- Needs the **Content** permissions: *view* sees the map and the preview; *create*, *edit* and *delete* unlock the matching buttons. Every change is recorded in the audit log.

### Page background
**Content › Page background** sets the picture behind every page of the web store and the customer app. *View* of the Content permissions lets you look, *edit* lets you change.
- **Picture**: one gallery of eight cards, pick one. Six are Qatar artworks (the *models*), each shown in the colour it will have: *Doha skyline* (the towers; the default), *Dhows on the Gulf*, *Souq Waqif*, *Desert dunes*, *Corniche and the Museum of Islamic Art* (these five stand on the bottom edge of every page) and *Islamic geometry* (a pattern that repeats softly over the whole page). Then *My picture* (JPG, PNG or WebP, up to 4 MB and at least 600 px wide; a wide picture works best) and *None* (the page colour only). Click a card, or move with the arrow keys; the live preview changes at once. **Replace** swaps your file when you save. **Remove picture** deletes it for good (it asks first) and the background goes back to the Qatar artwork you chose last.
- **How the picture sits** (*My picture* only): *On the bottom* (full width, standing on the bottom edge) or *Fill the page*.
- **Strength** from 2 to 50 %: low is calm and keeps text easy to read.
- **Page colour** replaces the page colour in light mode (dark mode keeps its own dark colour). It is refused when the text would be hard to read (contrast below 4.5 : 1 against the look's text colour); the page tells you before you save. **Artwork colour** tints all six Qatar artworks (it is hidden for *My picture* and *None*). **Use theme colour** on either goes back to following the current look, event looks included.
- The **live preview** (a phone and a web page, light or dark) follows every change at once. Nothing reaches customers until you press **Save changes**, which stays off until something changed. **Back to default** (asks first) brings back the Doha skyline, the original strength and the theme colours; a picture you uploaded stays under *My picture*.
- Customers see a saved change within a minute. Cards, bars and menus keep their own solid colour, so text never sits on the picture. Every save and every removed picture is in the audit log.

## 9. Reports & exports
**Reports** lists only the reports your role may see (sales, payments, refunds, stock, transfers, auctions, marketing…),
always limited to your branches. Large exports run in the background — collect them from **Exports** (links expire).

## 10. Dashboard numbers, System health and the Audit log
The dashboard shows only what your role looks after (a stock manager sees stock, a cashier sees money), and every figure is limited to your branches.
- **Sales today**: orders placed today (Qatar time, the day changes at midnight there), not cancelled and not waiting for their online payment, at their booked value (items, delivery and service fees, tax, less discounts). It says nothing about whether the money has arrived. An online order counts once its payment is confirmed.
- **Collected today**: money that really came in today: online payments captured plus cash and card collections staff recorded (cash on delivery, pay at pickup). Auction deposits are not counted.
- **Orders today**: the same orders as *Sales today*. The 14-day chart and the reports use the same definition, so the three always agree. The **Sales summary** report shows *Booked sales* (this figure) next to *Net sales*, which counts items only: item value, less discounts, less items cancelled after ordering, less refunds that the lines do not already explain (a cancellation or an item change is already taken off in the lines, so it is not taken off twice).
- An order split between branches is shown to each branch as its own part, to the cent, and the parts always add up to the order. A part a branch cancelled is not counted. A branch's *Collected today* is its own cash plus its share of online payments.
- **Low stock** counts items with a few left (their own minimum, or 3 when none is set) and shows how many are **out of stock** (only items the branch has held before).
- **System health** (super admins and people who manage settings): when each scheduled task last ran, which are overdue or failed (red), how many background jobs wait and how many failed. If a task is red, the work it does (expiring unpaid orders, confirming payments, sending scheduled campaigns) is not happening: tell your technical contact.
- **Audit log** shows the last 30 days unless you pick dates, and counts matching entries only up to 1,000 ("1,000+"): narrow the dates or the search to find older or more specific entries. A record's own trail (opened from its page) is not limited by date.

---

# دليل الإدارة (العربية)

## ١. الدخول والأمان
- افتح `/admin` وسجّل الدخول ببريدك أو هاتفك وكلمة المرور.
- **المصادقة الثنائية إلزامية.** عند أول دخول ستنتقل إلى **الملف الشخصي** لمسح رمز QR بتطبيق المصادقة، واحفظ رموز الاسترداد في مكان آمن (كل رمز يُستخدم مرة واحدة).
- فقدت هاتفك؟ اطلب من المشرف العام إعادة ضبط المصادقة الثنائية.
- كل إجراء يُسجَّل في **سجل التدقيق** باسمك ووقته وعنوان IP والقيم قبل وبعد التغيير.

## ٢. المؤسسة
| المهمة | المكان | ملاحظات |
|---|---|---|
| إضافة فرع | المؤسسة › الفروع › جديد | العنوان والموقع، ساعات العمل، العطل، مواعيد الاستلام، حدود الدفع عند الاستلام |
| مناطق التوصيل والرسوم | المؤسسة › المناطق ثم الفرع › المناطق | يمكن أن تخدم عدة فروع المنطقة نفسها برسوم وأولويات مختلفة. كل طلب توصيل يدفع رسوم المنطقة مهما كانت قيمة السلة (لا يوجد حد أدنى للطلب، والدفع عند الاستلام بلا رسوم إضافية؛ للمنطقة **حد أقصى للطلب** اختياري فقط). أضف **فترات التوصيل** (اليوم والفترة الزمنية والسعة) لكل فرع من الفروع › الفترات: متى وُجدت فترات توصيل لفرع يلزم العميل باختيار إحداها عند الدفع |
| الموظفون | المؤسسة › الموظفون | **إضافة موظف فرع** لمن يعمل في فرع واحد (وليس مسؤولًا): اختر الفرع وكلمة مرور مؤقتة وحدّد الميزات المسموحة له (أو اضغط قالبًا جاهزًا: مدير الفرع، مكتب الطلبات، أمين الصندوق / الاستلام، أمين المخزن، منسق التوصيل، قراءة فقط). يسجّل الدخول من جهاز لوحي أو حاسوب أو هاتف ويختار كلمة مرور خاصة به أولًا؛ وتُغيَّر ميزاته لاحقًا من *الميزات والفروع*. التفاصيل في [BRANCH_EMPLOYEES.md](BRANCH_EMPLOYEES.md). أدوار الشركة (المالية، التسويق) منفصلة وتُضبط من *إنشاء حساب على مستوى الشركة* |
| الأدوار | المؤسسة › الأدوار | مصفوفة الوحدات × الإجراءات. أدوار النظام لا تُحذف والمشرف العام مقفل |
| الإعدادات | المؤسسة › الإعدادات | مهلة الدفع، الولاء، إعدادات المزادات، وزر **طلب رقم هاتف بديل** (عام والعلامة: عند الإيقاف يتوقف التطبيق والمتجر عن طلبه وتُخفى الأرقام في لوحة التحكم وشاشات السائقين والموظفين وتبقى محفوظة). القيم السرية للكتابة فقط |

**أقل صلاحية ممكنة:** امنح كل شخص ما يحتاجه فقط وفي فروعه فقط. لا يمكن لأحد منح صلاحيات لا يملكها أو تعديل أدواره أو حالته.

## ٣. الكتالوج والأسعار
- **المنتجات › جديد**: المحتوى بالعربية والإنجليزية جنباً إلى جنب، ثم **المتغيرات** و**الصور** (اسحب للترتيب واكتب النص البديل باللغتين) و**الأسعار**.
- **رسوم توصيل إضافية للقطع الكبيرة**: من صفحة المنتج افتح **المواصفات والضمان** وابحث عن بطاقة **التوصيل**. اكتب **رسوم التوصيل الإضافية (ر.ق)** (0 = لا رسوم) واختر طريقة الاحتساب: **عن كل قطعة** (كل صندوق كبير يُضيف الرسوم: 3 صناديق = 3 أضعاف الرسوم) أو **مرة واحدة مهما كانت الكمية** (تُضاف الرسوم مرة واحدة حتى لو اشترى العميل كمية كبيرة). ثم اضغط *حفظ التغييرات*. تُضاف الرسوم إلى رسوم التوصيل عند الدفع (لطلبات التوصيل فقط وليس الاستلام من الفرع)، وتُحتسب متغيرات المنتج الواحد كمنتج واحد، وقسيمة التوصيل المجاني تلغيها مع رسوم المنطقة. يرى العميل ملاحظة صغيرة في صفحة المنتج وسطر «رسوم توصيل إضافية للقطع الكبيرة» في الإجمالي والفاتورة. وإذا أزال الفرع المنتج من الطلب لاحقاً (تعديل الأصناف) تنخفض رسومه الإضافية أيضاً. وفي استيراد وتصدير الكتالوج عمودان اختياريان لها: `extra_delivery_fee` و`extra_delivery_fee_mode` (`per_unit` أو `per_line`).
- **أولوية السعر**: المتغير+الفرع ← المنتج+الفرع ← المتغير ← المنتج. يمكن تعطيل المنتج في فرع فلا يُباع فيه أبداً. كل تغيير سعر يتطلب سبباً ويُحفظ في سجل الأسعار.
- **الاستيراد**: نزّل القالب واملأه وارفعه؛ تظهر الصفوف الخاطئة ويمكن تنزيلها.

## ٤. المخزون
- **مستويات المخزون**: المتوفر والمحجوز والمتاح لكل فرع، مع حدود دنيا وعليا للتنبيه. الصنف بلا حد أدنى خاص يُعدّ *منخفضاً* عند بقاء 3 أو أقل (الحد الافتراضي للمتجر، الإعداد `inventory.low_stock_default`)، وتستخدم بطاقة اللوحة وتقرير المخزون القاعدة نفسها، و*النافد* يعدّ الأصناف التي حملها الفرع من قبل فقط (صف فارغ لصنف لم يُخزَّن هناك قط ليس نافداً).
- **التسويات** (تلف، فقد، عُثر عليه) تحتاج موافقة شخص آخر.
- **التحويلات**: طلب ← موافقة (حجز في المصدر) ← إرسال ← استلام (جزئي أو تالف) ← إكمال.
- **الجرد**: ابدأ الجرد (الفرع كاملاً أو فئة مع فئاتها الفرعية)، امسح أو أدخل الكميات، أرسل، ثم يعتمد المدير الفروقات.
- **أوامر الشراء**: مسودة ← موافقة ← استلام البضاعة (جزئي/مرفوض، فاتورة المورد) ← إغلاق.

## ٥. الطلبات والاستلام والتوصيل
- قد يُقسَّم الطلب على عدة فروع، ولكل فرع مسار تنفيذ مستقل؛ تظهر الخطوات الصحيحة التالية فقط.
- طلبات الدفع الإلكتروني (SADAD) لا تُجهَّز قبل الدفع، وتنتهي بعد ٣٠ دقيقة مع تحرير المخزون.
- **الإلغاء**: طلبات العملاء تظهر داخل الطلب؛ اقبل أو ارفض مع ذكر السبب.
- **نقص الأصناف أثناء التجهيز (تعديل الأصناف)**: في طلب *مقبول* أو *قيد التجهيز* يستطيع موظفو الفرع (وأنت، إن كان لك حق تعديل الطلبات لذلك الفرع) تقليل الأصناف أو استبدالها أو إزالتها. تعرض صفحة الطلب **تعديلات الأصناف**: كل تعديل مع من أجراه ومتى والفرع والسبب والملاحظة وكل صنف (قبل ← بعد) والإجمالي قبل ← بعد والاسترداد. يُبلَّغ العميل بإشعار (داخل التطبيق ودفع، بلغته) ويرى التغيير في صفحة الطلب ويحصل على **فاتورة معدّلة** (الرقم نفسه، *فاتورة معدّلة · التعديل N*). لا يرتفع إجمالي الطلب أبداً: البديل لا يكلّف أكثر من الأصلي؛ تبقى رسوم التوصيل والخدمة؛ ويتبع الخصم والضريبة الوحدات المتبقية؛ وتُعاد للعميل نقاط الولاء المستبدلة التي لا يستوعبها الطلب الأصغر.
- **استرداد تعديل الأصناف**: إذا كان الطلب مدفوعاً إلكترونياً يتحول الفرق إلى طلب استرداد عادي (*تعديل الأصناف من الفرع*) في المالية ‹ المبالغ المستردة؛ يعتمده ويعالجه مستخدم مالي غير مقدّم الطلب. لا يُصرف أي مبلغ تلقائياً. الدفع عند الاستلام أو في الفرع: ينخفض المبلغ المطلوب تحصيله فقط. وإذا أُزيلت كل الأصناف تُلغى الحصة (أو الطلب كله) مع الاسترداد المعتاد.
- **تطبيقات الموظفين والسائقين — طريقة تغيير الحالة** (الإعدادات ‹ الدفع والرسوم): *أزرار (نقرة واحدة)* هو الافتراضي؛ و*اسحب للتأكيد* يطلب من الموظف أو السائق سحب مقبض فلا تتغير الحالة بنقرة خاطئة. يسري عند فتح التطبيق أو استئنافه في المرة القادمة.
- **الاستلام من الفرع**: امسح رمز QR للعميل (أو أدخل الرمز)، تحقق من الهوية، سلّم (يُسمح بالتسليم الجزئي)، وحصّل المبلغ عند الدفع في الفرع.
- **التوصيل**: عيّن سائقاً أو شركة توصيل؛ يحدّث السائق الحالة من هاتفه (`/admin/driver`) ويسجّل المبلغ المحصّل. يُجدوَل التوصيل على الفترة التي اختارها العميل. ولإعادة جدولة توصيل فاشل اختر تاريخاً جديداً وإحدى فترات الفرع المتاحة؛ ينتقل الحجز تلقائياً ولا تُعرض الفترة الممتلئة.
- **الطلبات المتروكة** (المبيعات ‹ الطلبات المتروكة؛ الرقم على القائمة هو السلات الخاملة ٣٠ دقيقة أو أكثر): عميل ترك منتجات في سلته. اختر *فتح* في الصف (أو قائمة ⋯ لـ *إرسال تذكير* / *تجاهل السلة*) لترى السلة بجانب القائمة. يمكنك تغيير الكمية وإزالة منتج (مع *تراجع*) و*إضافة منتج* بالاسم أو رمز SKU وتطبيق كود خصم أو إزالته؛ والإجماليات ورسوم التوصيل هي بالضبط ما سيدفعه العميل الآن. *إرسال تذكير* يرسل رسالة السلة المتروكة، ويعمل فقط للعملاء الذين وافقوا على الرسائل التسويقية، ضمن أقصى عدد تذكيرات لكل سلة (مرتان افتراضياً، ويشاركها التذكير التلقائي) وليس خلال ٢٤ ساعة من رسالة أخرى. *إنشاء الطلب للعميل* يفتح سلة الطلب عند الدفع بالمنتجات نفسها (اختر العنوان والموعد والدفع ثم أنشئ الطلب)؛ وبعدها تُغلق سلة العميل. *تجاهل السلة* يوقف التذكيرات (استخدم *تراجع* إن كان خطأ). تعديلاتك لا تعيد ضبط مدة خمول العميل ولا يُبلَّغ العميل بها؛ وإذا عاد العميل إلى سلته أثناء ذلك يُخبرك النظام ولا يُحفظ شيء. تحتاج صلاحية *عرض الطلبات* للاطلاع و*إنشاء الطلبات* للتغيير؛ وموظفو الفروع يرون سلات فرعهم.
- **التذكيرات التلقائية للسلال المتروكة** (البطاقة أعلى المبيعات ‹ الطلبات المتروكة): مفتاح كبير واحد (يُحفظ فوراً مع زر *تراجع*) ونافذة جانبية **إعدادات التذكير**. تأتي **متوقفة**، وتكتب البطاقة بجملة واضحة ما الذي سيحدث عند التفعيل، مثلاً: *«يصل تذكير إلى العملاء الذين تركوا سلتهم دون إكمال لمدة ساعة، ثم مرة أخرى بعد يوم، بين 08:00 و22:00 (بتوقيت قطر)، بحد أقصى مرتين»*. في النافذة اختر أحد ثلاثة جداول جاهزة (*هادئ*: تذكير واحد بعد 3 ساعات؛ *متوازن*، وهو الافتراضي: بعد ساعة وبعد يوم؛ *متابعة أكثر*: ساعة ويوم و3 أيام) أو اضبط كل تذكير بنفسك، وأقصى عدد تذكيرات لكل سلة، وساعات الهدوء (افتراضياً 22:00 إلى 08:00 بتوقيت قطر: التذكير الذي يحين ليلاً ينتظر حتى الصباح)، وطرق الوصول للعميل (إشعار الهاتف وصندوق التطبيق وواتساب عند إعداده)، وعرضاً اختيارياً لاستعادة العميل (كوبون مثل التوصيل المجاني)، ونص كل تذكير بالإنجليزية والعربية مع معاينة مباشرة. لا يُرسل أبداً لعميل أتمّ طلبه أو غيّر السلة أو أفرغها أو لم يوافق على الرسائل التسويقية أو تجاوز الحدود، ولا عند إيقاف *تذكير السلة* أو *رسائل الحملات* في إعدادات الإشعارات. تعرض البطاقة التذكيرات المرسلة والسلال المسترجعة والإيرادات المستعادة لآخر 7 أو 30 يوماً، وتعرض نافذة كل سلة تذكيراتها مع سبب أي تذكير لم يصل. يراه كل من يفتح الصفحة، ولا يغيّره إلا دور *marketing.edit* على مستوى الشركة (المدير ومدير التسويق). زر *إرسال تذكير* على سلة واحدة يُحتسب ضمن الحد نفسه. التفاصيل في [ABANDONED_CART_REMINDERS.md](ABANDONED_CART_REMINDERS.md).

## ٦. المالية
- **المدفوعات**: كل محاولة مع مرجع SADAD. تنبيهات: *اختلاف المبلغ* (معلّق للمراجعة) و*دفع متأخر* (بعد انتهاء الطلب — يُعالَج يدوياً ولا يُعاد الطلب تلقائياً).
- **المبالغ المستردة**: شخص يطلب و**شخص آخر يوافق**، ولا تتجاوز المبلغ المحصّل. إلى حين تفعيل واجهة الاسترداد من SADAD يتم الاسترداد بتحويل بنكي مع تسجيل المرجع.
- **النقد** (ثلاثة تبويبات):
  ١. *التحصيلات* — كل تحصيل عند الاستلام أو في الفرع.
  ٢. *بانتظار التسليم* — النقد الذي لا يزال بحوزة كل سائق أو موظف. **يستلمه** مدير الفرع أو المحاسب: عُدّوا النقد معاً وأدخل المبلغ المعدود، فيقارنه النظام بما تم تحصيله. الفرق يتطلب ملاحظة ويصبح **فرقاً** مفتوحاً؛ ولا يمكن لأحد استلام نقده بنفسه.
  ٣. *التسليمات والإيداعات* — كل عملية عدّ مع فرقها. تراجع المالية الفروقات المفتوحة (شخص لم يسلّم النقد ولم يستلمه). حدّد التسليمات و**أودع النقد** بمرجع البنك فينخفض رقم *في صندوق الفرع*.
  الاستلام والإيداع يتطلبان صلاحية `payments.edit` (مديرو الفروع والمحاسبون)؛ أما المحصّلون فتكفيهم `payments.create`.
- **المطابقة**: قارن مع تقرير تسوية SADAD وعالج كل بند مُعلَّم.

## ٧. المزادات
أنشئ المزاد وأضف القطع (المنتج، سعر البداية، السعر الاحتياطي، الزيادة)، واضبط منع القنص (مدة التمديد وعدد التمديدات)، والتأمين والشروط بالعربية والإنجليزية، ثم **انشر**. أثناء المزاد تعرض **شاشة الدلّال** المزايدات لحظياً بتوقيت الخادم. للفائز مهلة للدفع، ويُطبَّق عند عدم الدفع ما اخترته (عرض على المزايد التالي، إعادة العرض، أو لا شيء).
**تعديل القطع:** القطعة التي لم تُفتح بعد يمكن تعديلها بالكامل (الأسعار والأوقات والمنتج المرتبط) أو حذفها إن لم تكن عليها مزايدات. أما القطعة **المعروضة** فيمكن تغيير عنوانها ووصفها وصورتها فقط، والسعر الاحتياطي حتى أول مزايدة. ولمنح المزايدين وقتاً أطول استخدم **تمديد الوقت** في الشاشة المباشرة (من 30 ثانية إلى 24 ساعة مع ذكر السبب)؛ لا يقصّر مدة القطعة أبداً ومنفصل عن منع القنص. ويحتفظ المزاد المنشور دائماً بقطعة واحدة على الأقل.

## ٨. التسويق والمحتوى والإشعارات
- **العروض والقسائم**: فترات زمنية، حدود استخدام لكل عميل وإجمالية، وخيار الدمج. التوصيل المجاني يُدمج دائماً. *ينطبق على*: **السلة بالكامل** أو **فئات محددة** (مع فئاتها الفرعية) أو **منتجات محددة** — ابحث بالاسم أو الرمز SKU أو الصق قائمة رموز المنتجات/المتغيرات (حتى 200 منتج؛ استخدم الفئات لما يزيد). تُخصم القيمة من السطور المستهدفة فقط، ولا يتجاوز الخصم الثابت قيمتها، وإذا لم تكن منتجات القسيمة في السلة يُبلَغ العميل بأنها غير مؤهلة. ويمكن دمج تقييد الفرع مع أي منها.
- **الحملات**: تستهدف فقط العملاء الموافقين على التسويق؛ جدولة ومعاينة قبل الإرسال. *إرسال الآن* يعود فوراً وتُسلَّم الحملة في الخلفية: تعرض القائمة *قيد الإرسال* مع عدد من اكتمل ومن تم الوصول إليهم وتتحدث تلقائياً. لا يمكن لشخصين (أو للمجدول) إرسال الحملة نفسها مرتين، ولا يُراسَل عميل مرتين: وإذا انقطع الإرسال (مثلاً بسبب تحديث النظام) يستأنف تلقائياً بعد 30 دقيقة. وتنتهي الحملة *مرسلة* أو *أُرسلت جزئياً* إن تعذّر إرسال رسائل بعض العملاء (تذكر الأعداد كم عددهم)، ويسجّل سجل التدقيق `marketing.campaign_sent` للإرسال من اللوحة ومن المجدول.
- **الولاء والإحالات**: قواعد الكسب والاستبدال؛ التعديل اليدوي للنقاط يتطلب سبباً.
- **التقييمات**: قبول/رفض والرد على أسئلة المنتجات.
- **منسّق الصفحة الرئيسية** (المحتوى ‹ منسّق الصفحة الرئيسية): بقية أقسام الرئيسية (الفئات والمنتجات والعلامات والعروض والمزادات): رتّبها وجدولها وعدّل باللغتين وعاين ما يستقبله التطبيق.
- **بانرات الصفحة الرئيسية** (المحتوى ‹ بانرات الصفحة الرئيسية): بانرات الشرائح في الرئيسية، في التطبيق وفي المتجر الإلكتروني.
  - الصفحة خريطة للرئيسية من الأعلى إلى الأسفل، وكل **عارض شرائح** مفتوح ليُظهر شرائحه، وبقية الأقسام صفوف رمادية رفيعة لترى مكان كل عارض بدقة.
  - **إضافة عارض**: اختر مكانه (في الأعلى أو بعد قسم أو في الأسفل) واسمه (تراه أنت فقط) وشكل الصور (16:9 أو 21:9 أو 3:1 أو 4:3 أو 1:1) والتحرك التلقائي وعدد الثواني (3–15) والنقاط والعناوين فوق الصور والزوايا المستديرة وجدولاً اختيارياً. ينقل السهمان الأعلى والأسفل العارض قسماً واحداً في كل مرة (مع «تراجع»).
  - **إضافة شريحة**: صورة إنجليزية (مطلوبة) وصورة عربية (اختيارية)، اسحب الصورة إلى المربع أو اضغط عليه. تظهر **معاينة حية** باللغتين (يمين لليسار) وبالسمة الفاتحة والداكنة.
  - **وجهة الشريحة**: بدون رابط (الشريحة غير قابلة للضغط)، قسم، صفحة، منتج، علامة تجارية، مزاد، عنوان ويب (يبدأ بـ https:// فقط) أو نص بحث. إن حُذفت الوجهة لاحقاً تظهر علامة حمراء «رابط معطّل» ويرى العملاء الصورة بدون رابط.
  - رتّب الشرائح بالأسهم أو بسحب المقبض، وأخفِ/أظهر، وكرّر (النسخة مخفية حتى تنشرها)، واحذف (مع «تراجع»، ويمكن استعادة المحذوف خلال أسبوع). يتسع العارض لما يصل إلى 20 شريحة.
  - **أماكن أخرى**: بانرات صفحات الفئات ومنطقة المزادات بالطريقة نفسها. تحتاج صلاحيات **المحتوى**.
- **خلفية الصفحات** (المحتوى ‹ خلفية الصفحات): الصورة الهادئة خلف كل صفحة في المتجر الإلكتروني وتطبيق العملاء. يكفي «عرض» المحتوى للاطلاع و«تعديل» للتغيير.
  - **الصورة**: معرض من ثماني بطاقات، اختر واحدة. ست منها رسومات قطر الجاهزة (النماذج)، وكل بطاقة تعرض الرسم بلونه كما سيظهر: *أفق الدوحة* (الأبراج، وهو الأصل) و*الداو على الخليج* و*سوق واقف* و*كثبان الصحراء* و*الكورنيش ومتحف الفن الإسلامي* (هذه الخمسة تستقر على الحافة السفلية لكل صفحة) و*الزخرفة الإسلامية* (نقش يتكرر بهدوء على الصفحة كلها). ثم *صورتي* (JPG أو PNG أو WebP حتى 4 ميغابايت وبعرض 600 بكسل على الأقل) و*بدون* (لون الصفحة فقط). اضغط على البطاقة أو تنقّل بأسهم لوحة المفاتيح، وتتغير المعاينة المباشرة فوراً. **استبدال الصورة** يُطبَّق عند الحفظ، و**حذف الصورة** يمحو الملف نهائياً (بعد تأكيد) وتعود الخلفية إلى آخر رسم من رسومات قطر اخترته.
  - **مكان الصورة** (لـ«صورتي» فقط): في الأسفل بعرض الصفحة، أو تغطية الصفحة. **القوة** من 2 إلى 50٪: القوة المنخفضة هادئة وتُبقي النص سهل القراءة.
  - **لون الصفحة** يحل محل لون الصفحة في الوضع الفاتح (الداكن يحتفظ بلونه). يُرفض اللون إن صعبت قراءة النص عليه (تباين أقل من 4.5 : 1 مع لون نص المظهر)، وتنبهك الصفحة قبل الحفظ. **لون الرسم** يلوّن رسومات قطر الستة (ويختفي مع *صورتي* و*بدون*)، و**استخدام لون المظهر** يعيد اللون إلى لون المظهر الحالي.
  - **المعاينة المباشرة** (جوال وصفحة ويب، فاتح وداكن) تتبع كل تغيير فوراً، ولا يصل شيء للعملاء قبل **حفظ التغييرات** (معطّل حتى يتغير شيء). **العودة إلى الافتراضي** (بعد تأكيد) يعيد أفق الدوحة والقوة الأصلية وألوان المظهر وتبقى صورتك ضمن «صورتي». يرى العملاء التغيير خلال دقيقة، وتحتفظ البطاقات والأشرطة بلونها الصلب فلا يظهر النص فوق الصورة. كل حفظ وحذف للصورة يُسجَّل في سجل التدقيق.
- **قوالب الإشعارات**: خصّص أي رسالة لكل حدث وقناة ولغة باستخدام المتغيرات الظاهرة.
- **التحكم بالإشعارات** (المحتوى › التحكم بالإشعارات): شغّل أو أوقف أي إشعار وكل قناة من قنواته (الإشعار الفوري، داخل التطبيق، الرسالة النصية، واتساب، البريد وبطاقة الطلب الحية)، مثل *قبول الطلب* أو *الطلب جاهز*. يُحفظ كل مفتاح فوراً مع زر **تراجع**؛ و**إعادة إلى الافتراضي** يعيد صفاً (أو الكل بعد تأكيد). إيقاف إشعار يعني أن العملاء لا يسمعون عن تلك الخطوة (الطلب نفسه لا يتأثر، وتتوقف خطوة البطاقة الحية مع رسالتها). لا يمكن إيقاف رموز تسجيل الدخول أبداً، والقنوات غير المهيأة بعد تظهر باهتة مع رابط، ورحلات العملاء والرسائل التي ترسلها بنفسك لا يتم التحكم بها من هنا. يلزم صلاحية *notifications.view* للفتح و*notifications.edit* للتغيير. انظر [NOTIFICATION_CONTROLS.md](NOTIFICATION_CONTROLS.md).
- **الرسائل إلى العملاء** (العملاء ‹ حدّد عميلاً أو اضغط الطائرة الورقية في صفه ‹ *إرسال رسالة*؛ والسجل في التسويق ‹ رسائل العملاء): اكتب الرسالة باللغتين وأرسلها كإشعار و/أو واتساب. تقول النافذة دائماً ما حدث فعلاً: *أُرسلت إلى هاتف …*، أو *حُفظت في صندوق التطبيق فقط* (مع السبب: الإشعارات متوقفة على الهاتف، لا يوجد هاتف مسجّل، أوقف العميل الإشعارات الفورية، رفضت Google الإشعار)، أو *لم تُرسل* (مع القاعدة). **إذا لم تصل الرسالة**: اقرأ الإشعار الكهرماني بجانب زر *إرسال* (نص ناقص بإحدى اللغتين، أو لا موافقة تسويقية، أو «وصلته رسالة مؤخراً»: اضغط *أرسل رغم ذلك* لعميل واحد؛ يُسجَّل في سجل التدقيق ويُسمح به ٣ مرات لكل عميل في الساعة)، ثم نافذة النتيجة، ثم قسم *الرسائل* في صفحة العميل. التفاصيل خطوة بخطوة في [CUSTOMER_MESSAGES.md](CUSTOMER_MESSAGES.md) ‹ *الرسالة لم تصل*.

## ٩. التقارير والتصدير
تعرض **التقارير** ما يسمح به دورك فقط وضمن فروعك. التصديرات الكبيرة تعمل في الخلفية وتُستلم من **التصديرات** (الروابط مؤقتة).

## ١٠. أرقام لوحة التحكم وسلامة النظام وسجل التدقيق
تعرض اللوحة ما يتولاه دورك فقط (مدير المخزون يرى المخزون، وأمين الصندوق يرى المال)، وكل رقم محصور في فروعك.
- **مبيعات اليوم**: الطلبات المقدَّمة اليوم (بتوقيت قطر، ويتغيّر اليوم عند منتصف الليل هناك) دون الملغاة ودون التي تنتظر الدفع الإلكتروني، بقيمتها المسجَّلة (الأصناف ورسوم التوصيل والخدمة والضريبة ناقص الخصومات). لا يقول هذا الرقم إن كان المال وصل أم لا. ويُحتسب الطلب الإلكتروني بعد تأكيد دفعه.
- **المحصَّل اليوم**: المال الذي وصل فعلاً اليوم: المدفوعات الإلكترونية المستلمة مع التحصيلات النقدية وبالبطاقة التي سجّلها الموظفون (الدفع عند الاستلام والدفع في الفرع). تأمينات المزادات غير محتسبة.
- **طلبات اليوم**: هي الطلبات نفسها في *مبيعات اليوم*. والرسم البياني لـ 14 يوماً والتقارير تستخدم التعريف نفسه فلا تختلف الأرقام. ويعرض تقرير **ملخص المبيعات** *المبيعات المسجَّلة* (هذا الرقم) بجانب *صافي المبيعات* الذي يحتسب الأصناف فقط: قيمة الأصناف ناقص الخصومات ناقص الأصناف الملغاة بعد الطلب ناقص المبالغ المستردة التي لا تفسّرها السطور أصلاً (الإلغاء وتعديل الأصناف محسوبان في السطور فلا يُخصمان مرتين).
- الطلب المقسوم على عدة فروع يظهر لكل فرع بحصته إلى أقرب فلس، ومجموع الحصص يساوي الطلب دائماً. والحصة التي ألغاها فرع لا تُحتسب. و*المحصَّل اليوم* للفرع هو نقده الخاص مع حصته من المدفوعات الإلكترونية.
- **المخزون المنخفض** يعدّ الأصناف التي بقي منها القليل (حدّها الأدنى الخاص أو 3 إن لم يوجد حد) ويعرض عدد **النافد** (للأصناف التي حملها الفرع من قبل فقط).
- **سلامة النظام** (المشرفون العامون ومن يديرون الإعدادات): متى عملت كل مهمة مجدولة آخر مرة، وأيها متأخرة أو فاشلة (بالأحمر)، وكم مهمة بالانتظار في الخلفية وكم فشلت. إذا ظهرت مهمة حمراء فالعمل الذي تؤديه (إنهاء الطلبات غير المدفوعة، تأكيد المدفوعات، إرسال الحملات المجدولة) لا يحدث: أبلغ مسؤولك التقني.
- **سجل التدقيق** يعرض آخر 30 يوماً ما لم تحدد تواريخ، ويعدّ السجلات المطابقة حتى 1000 فقط («+1,000»): ضيّق التواريخ أو البحث لتجد الأقدم أو الأدق. أما سجل عنصر بعينه (المفتوح من صفحته) فلا تحدّه التواريخ.

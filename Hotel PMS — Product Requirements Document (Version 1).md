# Hotel PMS — Product Requirements Document (Version 1)

Sep 30, 2026 · @omi

## 1. Document overview

This document defines what version 1 of the Hotel PMS must do: a cloud property management system for one hotel, connected to Booking.com, Expedia, Airbnb and other OTAs through the Channex channel manager.

| Item | Detail |
| --- | --- |
| Product | Hotel PMS (property management system) with OTA connectivity |
| Release covered | Version 1 (core PMS for one hotel) |
| Channel manager | Channex, WhiteLabel plan |
| Document status | Draft for review |
| Related document | [Project plan](https://claude.ai/code/artifact/c31aafac-ed50-4fd2-a8b3-4a2234db402d) |

**Product summary.** Hotel staff use one web system to manage rooms, prices, bookings, guests, payments and housekeeping. Prices and availability flow automatically to every connected OTA, and OTA bookings flow back into the PMS within minutes, so a room is never sold twice.

**How to read requirement IDs.** Each requirement has an ID (for example FR-4.2) and a priority:

- **Must:** required for the version 1 launch.
- **Should:** planned for version 1; can move shortly after launch if time runs short.
- **Later:** outside version 1; listed for completeness.

## 2. Problem, goals and success metrics

Hotels that sell rooms on several OTAs without a connected system update each site by hand, which causes double bookings, wrong prices and lost staff time.

**Problems to solve:**

- Availability and prices are updated manually on each OTA, so one sale is not reflected elsewhere in time.
- Bookings arrive from many places (OTAs, phone, email, walk-in) and are tracked in notebooks or spreadsheets.
- Payment status is unclear: staff cannot easily tell whether a guest already paid the OTA.
- Managers lack reliable figures on occupancy, revenue and OTA commissions.

**Goals for version 1:**

1. One source of truth for rooms, prices, availability and bookings.
2. Automatic two-way sync with OTAs through Channex.
3. Fast daily operations: check-in, check-out, billing and housekeeping in one system.
4. Clear reports on occupancy, revenue and commission by source.

**Success metrics (measured over the first 3 months after launch):**

| Metric | Target |
| --- | --- |
| Double bookings caused by sync | 0 |
| OTA booking visible in the PMS after it is made | Within 5 minutes |
| Price or availability change visible on OTAs | Within 5 minutes |
| Check-in time for a guest with a booking | Under 3 minutes |
| Bookings tracked outside the PMS | None |
| System uptime | 99.5% or higher |

Targets are proposals to confirm with the first hotel.

## 3. Users and roles

Five staff roles use the system; guests do not log in to version 1.

| Role | Main tasks | Typical device |
| --- | --- | --- |
| Admin | Sets up the hotel, users, rooms, rates, taxes and the Channex connection | Computer |
| Manager | Sets prices and restrictions, manages bookings, views all reports | Computer, tablet |
| Receptionist | Creates bookings, checks guests in and out, takes payments, prints receipts | Computer at the front desk |
| Housekeeping | Sees rooms to clean and updates room status | Phone or tablet |
| Accountant | Reviews payments, invoices, OTA payouts and commissions; exports reports | Computer |

One person may hold several roles in a small hotel. Guests interact indirectly: through OTAs, by phone or email, and by receiving confirmation emails and receipts.

## 4. Scope

Version 1 covers everything one hotel needs to run daily operations and sell on OTAs; direct online booking, point of sale and multi-hotel features come in later versions.

**In scope for version 1:**

- Users, roles and permissions
- Hotel setup: profile, room types, rooms, rate plans, prices, restrictions, taxes, extras
- Availability and rates calendar with bulk updates
- Reservations from all sources, including automatic OTA bookings
- Front desk: arrivals, departures, check-in, check-out, room moves
- Guest profiles
- Billing: folios, payments, deposits, invoices and receipts
- Housekeeping room status
- Channex integration: two-way sync of rates, availability and bookings
- Reports and staff notifications
- Optional: a "Request a booking" form or WhatsApp button on the hotel website

**Out of scope for version 1:**

- Self-service booking engine on the hotel website
- Online card and mobile money payment gateway
- Restaurant and bar point of sale
- Automatic dynamic pricing
- Multiple hotels in one account
- Online check-in for guests
- Door lock and accounting software integrations
- OTA guest messaging and reviews
- Importing data from an older system

**Release plan:**

| Version | Includes |
| --- | --- |
| 1 | Core PMS for one hotel, connected to OTAs through Channex |
| 2 | Direct booking engine on the hotel website: pay at hotel first, then online payment |
| 3 | Restaurant and bar point of sale, with charges posted to the guest's room bill |
| 4 | Dynamic pricing; multiple hotels; online check-in; door lock and accounting integrations |

Each version starts once the previous one is stable. Version 1 stores a hotel ID on every record so version 4 can add more hotels without a rebuild.

## 5. Assumptions and open questions

No specific hotel is chosen yet, so version 1 is built to be configurable; these points are confirmed once the first hotel is known.

**Assumptions:**

| Topic | Assumption |
| --- | --- |
| Country and currency | Set in hotel settings; one main currency plus an optional second (e.g. USD) |
| Language | English interface first; built so a second language can be added |
| OTAs at launch | Booking.com, Expedia and Airbnb; others can be added through Channex |
| Hotel size | Up to about 100 rooms |
| Restaurant and bar | Not in version 1; breakfast and similar extras are charged to the room bill |
| Data import | Not needed; the hotel starts fresh |
| Card data | The PMS never stores full card numbers |
| Hosting | Cloud hosting with HTTPS on the hotel's own domain |

**Open questions:**

- [ ] Which country is the first hotel in, and what taxes and levies apply?
- [ ] Does that country require official fiscal receipts from a certified device or system?
- [ ] Which payment methods are used locally (cash, card, which mobile money providers)?
- [ ] Which guest details must be recorded for police or immigration?
- [ ] Is a second interface language needed?
- [ ] Is Payments by Booking.com available for the hotel's country?

## 6. System architecture and booking flow

The PMS is a cloud web application for one hotel on its own domain; it connects to one Channex property, and Channex connects to every OTA.

- **Web application:** used by staff in a browser on computer, tablet or phone.
- **Server and database:** hold all hotel data; every record carries a hotel ID.
- **Sync service:** a background queue that sends rate and availability changes to Channex and receives bookings.
- **Channex:** one property on the WhiteLabel plan ($130 + $7 per month).
- **OTAs:** Booking.com, Expedia, Airbnb and others, connected inside Channex.

&#91;embedded content: OTA booking flow · 8 steps plus a backup check\]

A new OTA booking travels to the PMS by webhook, is saved and acknowledged, and the reduced availability goes back out to every other OTA; the feed check catches anything a webhook missed.

## 7. Functional requirements: users and hotel setup

The admin must be able to set up the whole hotel, including users, rooms, rates and taxes, without developer help.

### 7.1 Users and access

| ID | Requirement | Priority |
| --- | --- | --- |
| FR-1.1 | Staff log in with email and password; passwords are stored hashed | Must |
| FR-1.2 | Staff can reset a forgotten password by email link | Must |
| FR-1.3 | Admin creates, edits and deactivates staff accounts | Must |
| FR-1.4 | Each user has one or more roles: Admin, Manager, Receptionist, Housekeeping, Accountant | Must |
| FR-1.5 | Screens and actions are limited by role (see section 14) | Must |
| FR-1.6 | Sessions time out after a period of inactivity set by the admin | Must |
| FR-1.7 | Activity log records who created, changed or deleted bookings, prices, payments and settings, and when | Should |
| FR-1.8 | Two-step login (code by email or authenticator app) | Later |

**Acceptance:** a receptionist cannot open rate settings or delete a payment; the activity log shows the user and time for each price change.

### 7.2 Hotel setup

| ID | Requirement | Priority |
| --- | --- | --- |
| FR-2.1 | Hotel profile: name, address, phone, email, logo, time zone, main currency, check-in and check-out times | Must |
| FR-2.2 | Room types: name, code, description, maximum adults and children, bed setup | Must |
| FR-2.3 | Rooms: number, floor, room type, active or inactive | Must |
| FR-2.4 | Rate plans per room type, e.g. Room Only, Bed & Breakfast, Non-refundable, each with meal plan and cancellation policy | Must |
| FR-2.5 | Base price per rate plan, plus seasonal and weekday/weekend prices | Must |
| FR-2.6 | Price per number of guests (occupancy-based pricing) | Should |
| FR-2.7 | Derived rates, e.g. Non-refundable = Room Only minus 10% | Should |
| FR-2.8 | Restrictions per date: minimum stay, maximum stay, closed to arrival, closed to departure, stop sell | Must |
| FR-2.9 | Cancellation policies: free until X days before arrival, then a set fee | Should |
| FR-2.10 | Taxes and levies: name, percentage or fixed amount, per night or per stay, included or added to price | Must |
| FR-2.11 | Extras: name, price, charged per stay, per night, per person or per person per night | Should |
| FR-2.12 | Payment methods list, editable by admin (e.g. cash, card, mobile money providers, bank transfer) | Must |
| FR-2.13 | Second currency with a manually set exchange rate | Should |
| FR-2.14 | Receipt and invoice settings: numbering format, footer text, tax registration number | Must |

**Acceptance:** the admin sets up 3 room types, 20 rooms, 2 rate plans and a tourism levy in under 1 hour, and the calendar shows correct prices with tax.

## 8. Functional requirements: calendar and reservations

The availability calendar is the single source of truth: every booking, block and price change updates it and is sent to Channex automatically.

### 8.1 Availability and rates calendar

| ID | Requirement | Priority |
| --- | --- | --- |
| FR-3.1 | Calendar grid by room type and date showing rooms available, rooms sold, price per rate plan and restrictions | Must |
| FR-3.2 | Show at least 365 days ahead; scroll by week or month | Must |
| FR-3.3 | Edit a single date's price, availability or restriction directly in the grid | Must |
| FR-3.4 | Bulk update for a date range and selected weekdays (e.g. all Fridays and Saturdays in December +20%) | Must |
| FR-3.5 | Block rooms for maintenance with a reason and date range; blocked rooms reduce availability | Must |
| FR-3.6 | Availability is calculated from rooms minus bookings minus blocks, never typed in by hand | Must |
| FR-3.7 | Every change is queued and sent to Channex (see section 12) | Must |
| FR-3.8 | Visual sync status per change: pending, sent, failed | Should |

### 8.2 Reservations

| ID | Requirement | Priority |
| --- | --- | --- |
| FR-4.1 | Create a booking for walk-in, phone, email or WhatsApp guests: dates, room type, rate plan, guests, price, source | Must |
| FR-4.2 | Receive new, modified and cancelled OTA bookings automatically from Channex | Must |
| FR-4.3 | Each booking has a unique PMS number and stores the OTA reservation number | Must |
| FR-4.4 | Booking statuses: Confirmed, Checked in, Checked out, Cancelled, No-show | Must |
| FR-4.5 | Booking list with search by name, phone, email or number; filters by dates, status, source | Must |
| FR-4.6 | Booking details: guests, dates, rooms, nightly prices, extras, source, payment collect and status, notes, history | Must |
| FR-4.7 | Modify dates, room type, guests and price of direct bookings, with price recalculated | Must |
| FR-4.8 | Cancel direct bookings, applying the cancellation policy fee if chosen | Must |
| FR-4.9 | OTA bookings are read-only for dates and price; changes come from the OTA | Must |
| FR-4.10 | Assign a specific room to a booking; auto-suggest a free clean room | Must |
| FR-4.11 | Warn and block saving when a booking would exceed availability | Must |
| FR-4.12 | Visual room chart (tape chart): rooms as rows, dates as columns, drag to move bookings | Should |
| FR-4.13 | Group bookings: several rooms under one booking and one bill | Should |
| FR-4.14 | Mark no-shows after the arrival date; release the room and apply the fee if chosen | Should |
| FR-4.15 | Booking confirmation email to the guest for direct bookings | Should |
| FR-4.16 | Booking request form or WhatsApp button on the hotel website, arriving as a request for staff to confirm | Should |

**Acceptance:** a booking made on Booking.com appears in the PMS within 5 minutes with the correct room type, dates, price and payment status; availability for those dates drops by one on every other OTA within 5 minutes.

## 9. Functional requirements: front desk and guests

Reception must be able to see the day at a glance and check a guest in or out in a few clicks.

### 9.1 Front desk

| ID | Requirement | Priority |
| --- | --- | --- |
| FR-5.1 | Dashboard for today: arrivals, departures, in-house guests, free rooms, rooms to clean, unpaid balances | Must |
| FR-5.2 | Check-in: confirm guest details, record ID or passport, assign room, take deposit, mark "ID verified" | Must |
| FR-5.3 | Check-in blocked if the room is not clean or out of order, unless a manager overrides | Should |
| FR-5.4 | Check-out: show the final bill, take remaining payment, print or email receipt, set room to dirty | Must |
| FR-5.5 | Check-out warns when a balance is unpaid; only a manager can check out with a balance | Must |
| FR-5.6 | Room move during a stay, with the reason recorded and prices kept or recalculated | Must |
| FR-5.7 | Extend stay or early departure, with availability checked and the bill updated | Must |
| FR-5.8 | Printable guest registration card with hotel terms and a signature line | Should |
| FR-5.9 | Night audit: close the day, post room charges for in-house guests, list no-shows | Should |

### 9.2 Guests

| ID | Requirement | Priority |
| --- | --- | --- |
| FR-6.1 | Guest profile: name, phone, email, nationality, address, date of birth | Must |
| FR-6.2 | ID details: document type, number, issuing country, expiry date | Must |
| FR-6.3 | Stay history per guest with total nights and total spent | Must |
| FR-6.4 | Detect likely duplicate profiles by email or phone and allow merging | Should |
| FR-6.5 | Additional guests on a booking, with names and ID where required | Should |
| FR-6.6 | Guest notes, preferences and blacklist flag | Later |

**Acceptance:** a receptionist checks in a guest with an existing booking, records the passport and takes a deposit in under 3 minutes; the room shows as occupied on the dashboard and the room chart.

## 10. Functional requirements: billing and payments

Every booking has one bill (folio) that shows what the guest owes, what was paid, by whom and how, including payments already collected by an OTA.

| ID | Requirement | Priority |
| --- | --- | --- |
| FR-7.1 | Each booking has a folio listing nightly room charges, extras, taxes, discounts and payments | Must |
| FR-7.2 | Post extras to a folio (breakfast, laundry, transfer) at the set price or an edited price | Must |
| FR-7.3 | Record payments with method, amount, currency, date, reference number and staff name | Must |
| FR-7.4 | Deposits and partial payments; balance due always shown | Must |
| FR-7.5 | Set payment status from Channex's `payment_collect` field: "Prepaid via OTA" or "Collect at hotel" | Must |
| FR-7.6 | Show OTA commission from Channex's `ota_commission` field where provided (Booking.com, Airbnb) | Must |
| FR-7.7 | Record "VCC charged" for bookings paid by an OTA virtual credit card | Must |
| FR-7.8 | Invoices and receipts with sequential numbers, hotel tax number and itemised taxes; print, PDF and email | Must |
| FR-7.9 | Payments and invoices cannot be deleted; corrections are made by reversal with a reason | Must |
| FR-7.10 | Discounts by amount or percentage, with a reason, limited by role | Should |
| FR-7.11 | Refunds recorded against the original payment | Should |
| FR-7.12 | Split a bill between guest and company, or between two guests | Should |
| FR-7.13 | Accept payment in a second currency, converted at the day's rate | Should |
| FR-7.14 | OTA payout tracking: expected amount per OTA booking, marked received when it reaches the bank | Should |
| FR-7.15 | Official fiscal receipt integration where the country requires it | To confirm |
| FR-7.16 | Online payment gateway for cards and mobile money | Later (version 2) |

**Card data rule:** the PMS never stores full card numbers or security codes. Staff view card details for OTA bookings in Channex or charge them through the hotel's card terminal, and the PMS records only the result.

**Payment status values:** Unpaid, Deposit paid, Partly paid, Paid, Prepaid via OTA, Refunded.

**Acceptance:** for a Booking.com booking prepaid online, reception sees "Prepaid via Booking.com" and a zero balance for the room; extras added during the stay show as a separate balance to collect.

## 11. Functional requirements: housekeeping, reports and notifications

Housekeeping status updates in real time, reports answer the manager's daily questions, and staff are alerted to new and cancelled OTA bookings.

### 11.1 Housekeeping

| ID | Requirement | Priority |
| --- | --- | --- |
| FR-8.1 | Room status: Clean, Dirty, Inspected, Out of order | Must |
| FR-8.2 | Room set to Dirty automatically at check-out | Must |
| FR-8.3 | Housekeeping list for today: departures, stay-overs, rooms to clean, priority for rooms with arrivals | Should |
| FR-8.4 | Phone-friendly screen where housekeeping staff mark rooms clean | Should |
| FR-8.5 | Maintenance requests with status | Later |

### 11.2 Reports

All reports can be filtered by date range and, where relevant, by source and room type.

| ID | Report | Priority |
| --- | --- | --- |
| FR-9.1 | Occupancy: rooms sold, rooms available, occupancy % per day and period | Must |
| FR-9.2 | Revenue: room revenue, extras, taxes, average daily rate (ADR), revenue per available room (RevPAR) | Must |
| FR-9.3 | Revenue and commission by source: each OTA, direct, walk-in | Must |
| FR-9.4 | Daily payments / end-of-day report by method and by staff member | Must |
| FR-9.5 | Arrivals, departures and in-house lists | Must |
| FR-9.6 | Cancellations and no-shows | Should |
| FR-9.7 | Outstanding balances and expected OTA payouts | Should |
| FR-9.8 | Guest register for police or immigration | Should |
| FR-9.9 | Export any report to Excel and PDF | Should |

**Report formulas:** occupancy = rooms sold ÷ rooms available; ADR = room revenue ÷ rooms sold; RevPAR = room revenue ÷ rooms available. Blocked rooms are excluded from rooms available.

### 11.3 Notifications

| ID | Requirement | Priority |
| --- | --- | --- |
| FR-10.1 | In-app alert to reception for new, modified and cancelled OTA bookings | Must |
| FR-10.2 | In-app alert to the admin when a sync to Channex fails or a booking cannot be mapped | Must |
| FR-10.3 | Email to chosen staff for new OTA bookings and cancellations | Should |
| FR-10.4 | Guest emails: booking confirmation and pre-arrival reminder with hotel details | Should |
| FR-10.5 | SMS and WhatsApp messages | Later |

## 12. Channex integration requirements

The PMS talks only to Channex, over its REST/JSON API; Channex handles every OTA connection ([Channex docs](https://docs.channex.io/)).

**Environments:** development and testing use the free staging environment (staging.channex.io); production uses the live API after Channex certification. The API key is sent in the `user-api-key` header, stored only on the server, and limited to the hotel's property.

### 12.1 Setup and mapping

| ID | Requirement | Priority |
| --- | --- | --- |
| IR-1.1 | Create the hotel's property, room types and rate plans in Channex through the API, and store the Channex IDs against each PMS record | Must |
| IR-1.2 | Keep Channex room types and rate plans in step when they are added or renamed in the PMS | Must |
| IR-1.3 | Embed Channex's channel mapping screen in the PMS with a one-time access token ([Channel IFrame](https://docs.channex.io/api-v.1-documentation/channel-iframe)) | Should |
| IR-1.4 | Admin guide for connecting Booking.com: select Channex as connectivity provider, enter Hotel ID, map all rooms and rates, then activate | Must |

### 12.2 Rates and availability sync

| ID | Requirement | Priority |
| --- | --- | --- |
| IR-2.1 | Send availability, prices and restrictions to Channex whenever they change | Must |
| IR-2.2 | Changes go through a queue with automatic retries, so nothing is lost when the internet or Channex is down | Must |
| IR-2.3 | Combine changes into batched date-range updates and respect Channex rate limits | Must |
| IR-2.4 | Full sync of at least 365 days ahead on first connection and on demand; Booking.com expects a full year of rates and availability ([Booking.com](https://developers.booking.com/connectivity/docs)) | Must |
| IR-2.5 | Nightly full sync as a safety net | Should |

### 12.3 Booking intake

| ID | Requirement | Priority |
| --- | --- | --- |
| IR-3.1 | Register a webhook for the hotel's property with events `booking_new`, `booking_modification`, `booking_cancellation` ([webhooks](https://docs.channex.io/api-v.1-documentation/webhook-collection)) | Must |
| IR-3.2 | Webhook endpoint uses HTTPS, checks the `X-Channex-Webhook-Secret` header and returns 200 OK quickly | Must |
| IR-3.3 | On a webhook, fetch the full revision from `GET /api/v1/booking_revisions/:id`, save it, update availability, then acknowledge it | Must |
| IR-3.4 | Every 15–20 minutes, check the booking revisions feed for unacknowledged revisions, as a backup | Must |
| IR-3.5 | Processing is idempotent: the same revision received twice creates one booking | Must |
| IR-3.6 | Handle unmapped room or rate alerts by notifying the admin | Must |

### 12.4 Booking fields stored

From each revision the PMS stores: OTA name, OTA reservation code, status, arrival and departure dates, rooms and nightly prices, guest details, services, currency, and the payment fields below ([bookings](https://docs.channex.io/api-v.1-documentation/bookings-collection)).

| Field | Meaning | PMS use |
| --- | --- | --- |
| `payment_collect` | `ota`, `property` or null (null usually means the hotel collects) | Sets payment status |
| `payment_type` | `credit_card`, `bank_transfer` or null | Shows how the hotel will be paid |
| `ota_commission` | Commission amount; Booking.com and Airbnb only | Commission reports |
| `guarantee` | Card provided with the booking | Not stored in the PMS; shown only as "card on file" |

### 12.5 Monitoring

| ID | Requirement | Priority |
| --- | --- | --- |
| IR-4.1 | Sync log listing each message sent and received, with result and time | Must |
| IR-4.2 | Alert the admin after repeated failed sends or when no webhook has arrived for a set period during expected activity | Must |
| IR-4.3 | Admin button to force a full resync | Must |

**Known limits of Channex:** the PMS cannot change or cancel OTA bookings through Channex; guests change them on the OTA. Channex cannot create OTA listings or update photos and amenities ([Channex](https://channex.io/connect-first-property)).

## 13. Data model

Every table below carries a `hotel_id`, so version 4 can add more hotels without restructuring; the main entities are:

| Entity | Key fields | Links to |
| --- | --- | --- |
| Hotel | name, address, time zone, currency, tax number, settings | All entities |
| User | name, email, password hash, roles, active | Hotel |
| Room type | name, code, max adults, max children, beds, Channex room type ID | Hotel |
| Room | number, floor, status (clean, dirty, inspected, out of order), active | Room type |
| Rate plan | name, meal plan, cancellation policy, derived-from rule, Channex rate plan ID | Room type |
| Daily rate | date, price, occupancy prices, min stay, max stay, closed to arrival/departure, stop sell | Rate plan |
| Room block | date range, reason | Room |
| Guest | name, phone, email, nationality, date of birth, ID type, ID number, ID expiry | Hotel |
| Booking | PMS number, source, OTA name, OTA reservation code, status, arrival, departure, payment collect, payment type, OTA commission, notes | Guest |
| Booking room | room type, rate plan, assigned room, adults, children, nightly prices | Booking, Room |
| Folio line | type (room, extra, tax, discount), date, description, amount | Booking |
| Payment | method, amount, currency, exchange rate, reference, received by, reversed flag | Booking |
| Invoice / receipt | number, date, totals, tax breakdown, PDF | Booking |
| Extra | name, price, pricing mode | Hotel |
| Tax | name, rate or amount, per night or per stay, included flag | Hotel |
| Channex revision | revision ID, booking ID, received at, acknowledged at, raw payload (card data removed) | Booking |
| Sync job | type, date range, payload, status, attempts, last error | Hotel |
| Activity log | user, action, record, old value, new value, time | User |

Prices and money are stored as exact decimals with their currency. Dates are stored in the hotel's time zone for stays and in UTC for timestamps.

## 14. Roles and permissions

Permissions follow the principle of least access: each role sees only what its work needs.

| Action | Admin | Manager | Receptionist | Housekeeping | Accountant |
| --- | --- | --- | --- | --- | --- |
| Hotel settings, users, taxes | Yes | No | No | No | No |
| Channex connection and resync | Yes | No | No | No | No |
| Room types, rooms, rate plans | Yes | Yes | No | No | No |
| Change prices and restrictions | Yes | Yes | No | No | No |
| View calendar | Yes | Yes | Yes | No | Yes |
| Create and modify bookings | Yes | Yes | Yes | No | No |
| Cancel bookings | Yes | Yes | Yes, with reason | No | No |
| Check in and check out | Yes | Yes | Yes | No | No |
| Check out with unpaid balance | Yes | Yes | No | No | No |
| Record payments | Yes | Yes | Yes | No | Yes |
| Reverse payments, give refunds | Yes | Yes | No | No | Yes |
| Give discounts | Yes | Yes | Up to a set limit | No | No |
| Update room status | Yes | Yes | Yes | Yes | No |
| View reports | Yes | Yes | Daily lists only | No | Yes |
| View activity log | Yes | Yes | No | No | Yes |

## 15. Non-functional requirements

The system must be fast, secure and reliable enough for a front desk that works around the clock.

| ID | Area | Requirement |
| --- | --- | --- |
| NFR-1 | Performance | Main screens load in under 2 seconds on a normal hotel internet connection |
| NFR-2 | Performance | Calendar with 365 days and 10 room types loads in under 3 seconds |
| NFR-3 | Sync speed | Rate and availability changes sent to Channex within 1 minute; OTA bookings saved within 5 minutes |
| NFR-4 | Availability | 99.5% uptime per month, excluding announced maintenance at night |
| NFR-5 | Resilience | Sync queue survives restarts; no change or booking is lost if the server or internet drops |
| NFR-6 | Security | HTTPS everywhere; passwords hashed; API keys and secrets kept only on the server |
| NFR-7 | Security | Role-based access checked on the server for every action, not only hidden in the screen |
| NFR-8 | Security | Login attempts limited to block password guessing |
| NFR-9 | Card data | No full card numbers or security codes stored, logged or displayed by the PMS |
| NFR-10 | Privacy | Guest ID data visible only to roles that need it; access logged; retention period set per local law |
| NFR-11 | Backups | Automatic daily database backups kept for at least 30 days; restore tested before launch |
| NFR-12 | Audit | Payments, invoices and cancellations are never deleted; changes are logged |
| NFR-13 | Usability | Works on current Chrome, Edge, Safari and Firefox; screens adapt to computer, tablet and phone |
| NFR-14 | Usability | A new receptionist can make a booking and check in a guest after 1 hour of training |
| NFR-15 | Localisation | All interface text stored in translation files; dates, numbers and currency formatted per hotel settings |
| NFR-16 | Time | All stay dates follow the hotel's time zone |
| NFR-17 | Maintainability | Automated tests cover pricing, availability, billing and Channex sync |
| NFR-18 | Monitoring | Server errors and failed syncs are logged and alert the developer |

## 16. Delivery milestones and launch criteria

Version 1 is built in six milestones, each ending with a working, testable part of the system; dates are set once development starts.

1. **Foundation:** hosting, database, login, roles, hotel profile, activity log. Channex staging account opened.
2. **Rooms and rates:** room types, rooms, rate plans, prices, restrictions, taxes, availability calendar with bulk updates.
3. **Reservations and front desk:** bookings from all direct sources, room assignment, dashboard, check-in, check-out, room moves, guest profiles.
4. **Billing:** folios, extras, payments, deposits, invoices and receipts, end-of-day report.
5. **Channex integration:** property setup, rate and availability sync queue, webhooks, feed backup, payment fields, sync log and alerts. Tested on staging, then Channex certification.
6. **Housekeeping, reports and pilot:** room status, reports, notifications; pilot run with the first hotel before switching on live channels.

**Launch criteria (all must pass):**

- [ ] All Must requirements delivered and tested
- [ ] Channex certification passed
- [ ] Test bookings from Booking.com, Expedia and Airbnb arrive correctly: new, modified and cancelled
- [ ] Price and availability changes appear on each OTA within 5 minutes
- [ ] No double booking in a test of simultaneous bookings for the last room
- [ ] A full day of hotel operations run in the pilot with no data errors
- [ ] Backups restored successfully in a test
- [ ] Staff trained and a short user guide delivered
- [ ] All rooms and rate plans mapped on every OTA before channels are activated

## 17. Risks and mitigations

The biggest risk is a sync failure that causes a double booking, so most mitigations protect the connection to Channex.

| Risk | Impact | Mitigation |
| --- | --- | --- |
| Sync failure or lost webhook causes a double booking | High | Retry queue, feed check every 15–20 minutes, nightly full sync, alerts on failures |
| Rooms or rates wrongly mapped on an OTA | High | Map everything before activating; launch checklist; unmapped-booking alerts |
| Activating a channel too early wipes OTA prices and availability | High | Admin guide and checklist; activate only after full mapping and first full sync |
| Channex certification takes longer than planned | Medium | Start on staging early; follow the PMS Guide; test all booking cases before applying |
| Hotel's internet goes down | Medium | Cloud hosting keeps sync running; reception works on mobile data if needed |
| Card data handled insecurely | High | Never store card numbers; use Channex and the card terminal for card details |
| Local tax or fiscal receipt rules not met | Medium | Confirm rules for the hotel's country before launch (open question in section 5) |
| Staff keep using notebooks or spreadsheets | Medium | Simple screens, training, pilot period with support |
| Scope grows before launch | Medium | Keep version 2–4 items out of version 1; review new requests against this PRD |
| Channex pricing or terms change | Low | Review Channex terms yearly; keep the integration in one module so it can be replaced |

## 18. Glossary and sources

| Term | Meaning |
| --- | --- |
| ADR | Average daily rate: room revenue divided by rooms sold |
| ARI | Availability, rates and inventory sent from the PMS to OTAs |
| Channel manager | Service that connects the PMS to many OTAs; here, Channex |
| Folio | A guest's bill: charges and payments for one booking |
| Mapping | Linking each PMS room type and rate plan to its match on an OTA |
| Occupancy | Rooms sold divided by rooms available |
| OTA | Online travel agency, e.g. Booking.com, Expedia, Airbnb |
| PCI DSS | Security standard for handling card data |
| PMS | Property management system |
| RevPAR | Revenue per available room: room revenue divided by rooms available |
| Stop sell | Closing a room type for sale on chosen dates |
| VCC | Virtual credit card that an OTA issues to pay the hotel |
| Webhook | A message Channex sends to the PMS when something happens, such as a new booking |

**Sources:**

- [Channex documentation](https://docs.channex.io/)
- [Channex pricing](https://channex.io/pricing)
- [Channex: connect your first property](https://channex.io/connect-first-property)
- [Channex webhooks](https://docs.channex.io/api-v.1-documentation/webhook-collection)
- [Channex bookings](https://docs.channex.io/api-v.1-documentation/bookings-collection)
- [Channex channel iframe](https://docs.channex.io/api-v.1-documentation/channel-iframe)
- [Channex Booking.com mapping guide](https://docs.channex.io/channel-mapping-guides/booking.com)
- [Booking.com connectivity documentation](https://developers.booking.com/connectivity/docs)
- [Payments by Booking.com FAQs](https://partner.booking.com/en-us/help/policies-payments/payment-products/payments-bookingcom-faqs)

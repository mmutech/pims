# 16 - User Guide

This guide explains how to use the Procurement and Inventory Management System
(PIMS/IMS) from a normal user's point of view. It covers signing in, moving
around the application, and completing the day-to-day tasks in each module.

- For role and permission details, see [11 - Role and Permission Matrix](11-permission-matrix.md).
- For screen-level design notes, see [12 - UI Navigation and Screens](12-ui-navigation-and-screens.md).
- For the mobile companion app, see [15 - Mobile Companion App](15-mobile-stock-count.md)
  and the quick walkthrough in this guide.

The application URL is provided by your administrator. The examples in this
guide use `http://localhost:8000`, the default local address.

## 1. Getting started

### 1.1 Signing in

1. Open the application URL. The sign-in page is shown for guests.
2. Enter your work email address and password.
3. Optionally select **Remember me** to stay signed in on a trusted computer.
4. Select **Log in**.

Only active accounts can sign in. If the account is suspended or deactivated,
sign-in is refused with a message asking you to contact your administrator.
Repeated failed attempts are rate limited.

After sign-in you are taken to the dashboard. The sidebar only shows modules
your role is allowed to use. Typing a URL directly does not bypass security:
the server checks the permission again on every request.

### 1.2 First-time and forgotten passwords

- New accounts are created by an administrator. Use the temporary password you
  were given, then change it from **My Profile**.
- If you forget your password, use **Forgot your password?** on the sign-in
  page. A reset link is sent to your email address. Email delivery must be
  configured by an administrator; if no message arrives, ask your administrator
  to reset the password for you.
- If email verification is enabled, open the verification message before
  signing in. The mobile app also requires a verified email address.

### 1.3 Changing your password or profile

1. Open the user menu at the bottom of the sidebar.
2. Select **My Profile**.
3. Update your name, email address, or password.
4. Save the change.

The profile page also shows your employee number, job title, department, cost
centre, phone number, roles, warehouse access, last login, and email
verification state.

### 1.4 Signing out

Open the user menu and select **Log out**. Always sign out on shared computers.
The mobile app has its own sign-out action that revokes the device token.

## 2. Understanding the screen layout

| Area | What it does |
|------|--------------|
| Sidebar | Module navigation. Groups expand and only show permitted items. |
| Top bar | Page title, breadcrumbs, notification bell, appearance toggle, user menu. |
| Page header | Title, description, and the primary action for the screen. |
| Filter bar | Search, status, and other filters above tables. Filters apply when changed. |
| Table | Paged records with row actions such as view, edit, or workflow actions. |
| Detail pages | Header summary, workflow actions, tabs, and related records. |
| Footer/pagination | Page navigation for long lists. |

Common conventions:

- Status is shown as a coloured badge. Colours are consistent but the text is
  the authoritative value.
- Destructive actions ask for confirmation in a modal before the request is
  sent.
- Validation errors appear next to the field that caused them and at the top of
  the form.
- Success and failure messages appear as a temporary banner.
- A lock or missing button means your role does not hold the required
  permission for that action.
- Money is displayed with two decimals; quantities may show up to four
  decimals. Values are stored as fixed-precision decimals, never floating
  point.

## 3. Dashboard and notifications

### 3.1 Dashboard

The dashboard is the landing page after sign-in. It shows:

- KPI cards you are permitted to see: inventory value, expiring stock in the
  next 30 days, slow-moving lines, open purchase orders, project consumption
  for the current month, and pending approvals.
- A six-month stock movement chart (inbound and outbound quantities) when you
  can view inventory reports.
- A recent activity feed. **View all** opens the full activity log if you have
  audit access.

Every KPI and chart is already scoped to your warehouses, projects, and
business unit. If a card is missing, your role lacks the matching report
permission; it is not a loading error.

### 3.2 Notifications

The bell in the top bar shows unread notifications. Selecting it opens the
notification centre at **Notifications**.

- Filter by read status (all, unread, read) and by category.
- Categories are Approvals, Account and security, Inventory, Documents, and
  System.
- Select a notification to open the related record, where one exists.
- Use **Mark read**, **Mark unread**, **Mark all as read**, or the delete icon
  to manage the list.
- Notifications are written to the database immediately. Email copies are sent
  only when mail is enabled by an administrator.
- Low-stock alerts are raised when an outbound movement takes an item to or
  below its reorder level. The same item/warehouse combination is alerted at
  most once per day.
- Document notifications are sent to the document owner when a tracked status
  changes, for example when a requisition is submitted or a GRN is posted.

## 4. Organization and master data

These screens hold the reference data that every transaction uses. Master data
is normally owned by administrators, inventory officers, and procurement
officers; the exact permissions are listed in the permission matrix.

### 4.1 Business units

**Organization > Business Units**

- Create, edit, search, and deactivate business units.
- Each record has a unique code, name, description, and active flag.
- A business unit is referenced by projects, warehouses, and some documents.

### 4.2 Departments

**Organization > Departments**

- Departments group users and own requisitions, cost centres, and projects.
- Fields: unique code, name, description, active flag.

### 4.3 Cost centres

**Organization > Cost Centres**

- Cost centres support budget and consumption reporting.
- Optionally linked to a department.
- Fields: code, name, department, description, active flag.

### 4.4 Projects

**Organization > Projects**

- Projects are used for capital work, consumption tracking, and project-scoped
  approvals and reports.
- Fields: code, name, department, cost centre, manager, description, start and
  end dates, status, budget amount, currency, active flag.
- Status values are defined by the project status enum (for example planned,
  active, on hold, completed, cancelled).
- Add project members from the project record so they can see project-scoped
  reports and raise project requisitions.

### 4.5 Warehouses

**Warehouses**

- The list supports search and type filtering.
- Create a warehouse with business unit, unique code, name, type, address
  details, contact details, manager, and active flag.
- Open a warehouse to manage:
  - **Locations** such as receiving, quarantine, in-transit, or storage areas.
  - **Bins** inside a location.
  - **Access**: grant users view, operate, approve, or manage access to the
    warehouse, and revoke access when it is no longer needed.
- Warehouse access controls which stock, counts, and reports a user can see.
  Users with global access can see all warehouses.

### 4.6 Units of measure

**Catalog > Units of Measure**

- Create units with a unique code, name, type, and decimal places.
- Examples: EA (each), M (metre), KG (kilogram), L (litre).
- A unit that is referenced by an item cannot be deleted, and cannot be
  deactivated while active items use it.

### 4.7 Item categories

**Catalog > Categories**

- Categories may be nested up to five levels. A category cannot be its own
  parent or be moved under one of its descendants.
- Fields: code, name, GL code (auto-generated when blank), parent category,
  description, batch tracking, serial tracking, quality-inspection requirement,
  active flag.
- Category settings influence new items, inspections, and stock handling.
- A category with active items cannot be deactivated; a category with
  subcategories or items cannot be deleted.
- Use **Import** to load or update many categories from a spreadsheet. See
  [18 - Data Import Reference](18-data-import-reference.md).

### 4.8 Items

**Catalog > Items**

The item list supports search, category filter, and tracking-type filter.

Creating an item:

1. Select **New item**.
2. Enter a unique item code or leave it blank to generate the next `NIV-` code, then enter the item name and an optional item class (for example `STOCK` or `CAPITAL`).
3. Choose the category and base unit of measure.
4. Choose the tracking type: none, batch, serial, or batch and serial.
5. Optionally add description, brand, model, manufacturer part number, minimum
   and maximum stock, reorder level, reorder quantity, standard cost, valuation
   method, inspection requirement, and shelf life.
6. Save.

Open an item to manage additional data:

| Tab / section | Purpose |
|---------------|---------|
| Overview | Identity, classification, stock policy, and valuation settings. |
| Specifications | Technical attributes such as voltage, size, or material, each with an optional unit. |
| Units | Alternate units and conversion factors. The base unit is fixed. |
| Batches | Batch number, manufacture date, expiry date, and supplier. Expiry cannot precede manufacture. |
| Serial numbers | Unique serials, optionally linked to a batch and warehouse. |

Rules:

- Codes are uppercase and immutable after creation.
- Tracking type cannot change once batches or serials exist.
- An item with batches or serials cannot be deleted.
- Standard cost cannot be negative; maximum stock must be at least minimum
  stock; reorder level and quantity cannot be negative.
- Items can be imported or updated by code. See
  [18 - Data Import Reference](18-data-import-reference.md).

### 4.9 Suppliers

**Suppliers**

- Search and filter by status.
- Create or edit a supplier with code, name, legal name, tax identification
  number, registration number, contact details, address, contact person, and
  notes.
- Open a supplier to view its profile, contacts, and related documents.
- Supplier status controls whether the supplier can be used on new sourcing and
  purchase documents. Approval of a supplier requires the supplier approval
  permission and cannot be performed by the creator.
- Supplier registration may also be routed through a configured approval flow.

## 5. Procurement

The procurement cycle is: requisition, request for quotation (optional),
supplier quotation, quotation evaluation, purchase order, then receiving.
Documents move through configurable approval flows. Buttons are shown only when
the document state and your permissions allow the action.

### 5.1 Purchase requisitions

**Procurement > Requisitions**

1. Select **New requisition**.
2. Choose the requesting department and business unit.
3. Optionally choose a cost centre, project, and suggested supplier.
4. Set the required-by date, currency, and a justification of at least 10
   characters.
5. Add one or more lines: item, quantity, unit, estimated unit price, and any
   line notes.
6. Save as draft, review, then **Submit** for approval.
7. Approvers can approve in full, approve reduced quantities, reject, or return
   the requisition for correction. A partially approved requisition records the
   approved quantity per line.
8. An approved requisition can be converted into an RFQ or purchase order,
   depending on your process and permissions.

A requisition cannot be edited once it leaves draft. Cancellation is available
while the document is still open. Submitted, approved, converted, rejected, and
cancelled states are recorded in the approval history and activity log.

### 5.2 Requests for quotation

**Procurement > Requests for Quotation**

1. Select **New RFQ**.
2. Choose the business unit, enter a title and description, and set the closing
   date.
3. Add the items and quantities being sourced, and select the suppliers to
   invite.
4. Save, then **Issue** the RFQ to the selected suppliers.
5. Record supplier responses as quotations (see below).
6. When quoting is complete, the RFQ can be closed or awarded. Awarding an RFQ
   creates or supports the evaluation and purchase order process.

### 5.3 Supplier quotations

**Procurement > Supplier Quotations**

1. Select **New quotation**.
2. Choose the supplier, currency, validity date, lead time, payment terms, and
   warranty terms.
3. Add quoted lines with item, quantity, unit price, and any discounts or
   notes.
4. Save, then **Submit** the quotation.
5. Quotations can be withdrawn, accepted, or rejected as the evaluation
   proceeds.

### 5.4 Quotation evaluation

Open an RFQ and start or open the evaluation. The evaluation compares submitted
quotations using weighted criteria such as price, lead time, quality, and
supplier performance. The recommended supplier is recorded and submitted for
approval. After approval, the evaluation can be used as the source for a
purchase order. The evaluation screen shows scores and the recommendation.

### 5.5 Purchase orders

**Procurement > Purchase Orders**

1. Select **New purchase order**.
2. Choose the supplier and delivery warehouse.
3. Optionally link the source purchase requisition and/or accepted supplier
   quotation. Unsourced purchase orders are blocked unless the system is
   configured to allow emergency procurement.
4. Enter currency, payment terms, incoterms, and expected delivery date.
5. Add order lines with item, quantity, unit price, and delivery details.
6. Save, then **Submit** for approval.
7. Approved orders can be received. Status becomes partially received or fully
   received as GRNs are posted.
8. Use **Amend** to propose a numbered amendment to an approved order. The
   amendment follows its own approval flow.
9. **Close** an order when no further receipts are expected, or **Cancel** it
   while the state allows cancellation.

### 5.6 Approvals for procurement documents

Documents submitted for approval appear in **Approvals > My Approvals** for the
assigned approver. See section 10 for the approval actions.

## 6. Receiving and quality inspection

The receiving chain is: Store Receipt Advice (SRA), delivery verification,
quality inspection (when required), Goods Received Note (GRN), and supplier
returns. Only accepted quantities become available stock.

### 6.1 Store receipt advice

**Receiving > Receipt Advices**

1. Select **New receipt advice**.
2. Choose the approved purchase order.
3. Enter expected delivery date, vehicle number, driver name and phone, and the
   delivery note number.
4. Add the expected lines and quantities, then save.
5. **Submit** the advice. It moves to pending verification.
6. On the SRA record, verify each line against the physical delivery. Record
   verified, damaged, and short quantities. Verification cannot exceed the
   delivered quantity.
7. If any line requires inspection, the SRA moves to pending inspection and GRN
   creation is blocked until inspection is complete. Otherwise it moves to
   verified.

### 6.2 Quality inspection

Quality inspectors open the SRA and start an inspection. For each line, record:

- inspected quantity,
- accepted quantity,
- rejected quantity,
- quarantined quantity,
- findings with type and severity.

The inspection result is passed, failed, or partially passed. Only accepted
quantities can be received into available stock. Rejected and quarantined
quantities never become available. Inspection evidence is recorded in the
inspection notes and findings.

### 6.3 Goods received note

**Receiving > Goods Received Notes**

1. From a verified or inspected SRA, select **Create GRN**.
2. Review accepted and rejected quantities, batch or serial details, and bin
   assignments.
3. Save the draft, then **Post** it.
4. Posting writes the receipt through the inventory posting engine and updates
   the purchase order received quantities. Posting is idempotent: repeating the
   request does not post twice.
5. A posted GRN can be **Reversed** with a reason. Reversal posts a compensating
   stock transaction and reduces the received quantities. Reversal requires a
   different permission from posting.

### 6.4 Supplier returns

**Receiving > Supplier Returns**

1. Select **New supplier return**.
2. Choose the supplier and warehouse, optionally link the original GRN, and
   enter the reason, return date, and credit note number.
3. Add the returned items, quantities, and batch or serial details.
4. Save, assess if required, then **Post**.
5. Posting removes the stock from the selected location and writes the ledger.
   A return cannot exceed available stock. A posted return cannot be edited;
   use cancellation or a compensating document where the state allows it.

## 7. Inventory

### 7.1 Stock balances

**Inventory > Balances**

The balance list shows on-hand, reserved, and available quantities by warehouse,
item, location, bin, batch, or serial. Use search and filters to narrow the
list. Available quantity is on-hand minus reserved quantity. A negative
available balance is never allowed.

### 7.2 Stock transactions

**Inventory > Stock Transactions**

This is the read-only transaction register. Each transaction has a document
number, type, warehouse, status, posting date, and lines. Open a transaction to
see its ledger effect and any reversal. The ledger itself is append-only:
corrections are compensating entries, never edits to posted rows.

### 7.3 How quantities move

| Movement | Typical source |
|----------|----------------|
| Receipt | Posted GRN |
| Issue | Posted stock issue |
| Transfer out / in | Transfer dispatch and receipt |
| Adjustment in / out | Posted stock adjustment |
| Return in / out | Material return or supplier return |
| Opening balance | Opening-balance adjustment |
| Reversal in / out | Reversal of a posted transaction |

## 8. Distribution

Distribution covers internal demand: material requisitions, stock issues,
inter-warehouse transfers, returns, and project consumption.

### 8.1 Material requisitions

**Distribution > Material Requisitions**

1. Select **New requisition**.
2. Choose the requesting department, optional cost centre and project, and the
   destination warehouse.
3. Enter the purpose, required-by date, and priority.
4. Add lines with item, requested quantity, and unit.
5. Save, then **Submit** for approval.
6. Approval may be full or partial. Approved quantities drive reservation.
7. Once approved, a store user **Reserves** stock. The system walks available
   warehouse stock, reserves what it can, and creates backorders for any
   uncovered balance.
8. Stock is issued against the reservation. Partial issues are supported; the
   requisition becomes partially issued or issued.
9. The recipient **Acknowledges** receipt. The issuer cannot acknowledge on the
   recipient's behalf unless they hold the workflow override permission, and
   the exception is audited.
10. Close the requisition when the outstanding quantity is resolved.

### 8.2 Stock issues

**Distribution > Stock Issues**

1. Select **New stock issue**.
2. Choose the recipient and issuer, and set the issue date.
3. Add lines from an approved requisition and its reservation, selecting batch
   or serial where the item is tracked.
4. Save the draft, then **Post**.
5. Issued quantity cannot exceed the reserved quantity. Posting decreases
   on-hand and reserved stock and records project or department consumption.
6. A posted issue can be reversed with a reason. Cancellation is limited to
   drafts.

### 8.3 Stock transfers

**Distribution > Stock Transfers**

1. Select **New transfer**.
2. Choose source and destination warehouses (they must differ), a reason, and
   an optional required-by date.
3. Add the items and quantities.
4. Save, then **Submit** for approval.
5. After approval, **Dispatch** from the source. Dispatch can be partial.
   Dispatched stock leaves the source on-hand and enters in-transit stock.
6. At the destination, **Receive** the transfer. Good units go to the
   destination warehouse; damaged units go to quarantine; missing units remain
   in transit.
7. Record any discrepancy (short, damaged, missing, or over) and resolve it as
   return to source, write-off, claim, or replacement. The first two post stock
   movements; the others record the outcome.
8. The transfer completes only when every dispatched quantity is accounted for
   and no discrepancy remains pending.

### 8.4 Material returns

**Distribution > Material Returns**

1. Select **New return**.
2. Choose the return type (project or department), the warehouse, the original
   stock issue, the person returning the material, and the reason.
3. Add the returned lines and quantities. A line cannot exceed the original
   issued quantity less earlier returns.
4. Save, then **Assess** each line. The assessment records the condition and
   splits the returned quantity into accepted and rejected.
5. **Post** the return. Only accepted good-condition quantities re-enter
   available stock. Damaged, defective, quarantined, and repairable quantities
   go to quarantine or repair holding. Disposal-pending lines can only be
   disposed of or returned to the supplier.
6. The person returning the material cannot assess their own return unless they
   hold the workflow override permission.

### 8.5 Project consumption

**Distribution > Project Consumption**

This read-only view aggregates posted issue value and quantity by project and
item. Use it to review what each project has consumed. Historical cost is not
rewritten by later returns; subsequent issues reflect the current position.

## 9. Inventory control and stocktaking

### 9.1 Stock adjustments

**Inventory Control > Stock Adjustments**

Use an adjustment for damage, theft, obsolescence, count correction,
reclassification, opening balance, or system correction.

1. Select **New adjustment**.
2. Choose the warehouse, adjustment type (increase or decrease), reason code,
   and a reason description.
3. Add lines with item, location, batch or serial, signed quantity, and unit
   cost. All lines in one document must move in the same direction.
4. Save as draft, then **Submit**.
5. Adjustments at or above the configured value threshold require approval.
   Below-threshold adjustments can be posted directly when you hold the posting
   permission.
6. **Post** the approved adjustment. Posting writes adjustment-in or
   adjustment-out ledger entries.
7. A posted adjustment can be **Reverse**d with a reason. The original poster
   cannot reverse their own adjustment.
8. Only drafts can be deleted. Cancellation is available in draft, pending, and
   approved states.
9. The creator cannot post their own adjustment.

### 9.2 Stock counts

**Inventory Control > Stock Counts**

Count types are full, cycle, and blind. A full count covers a warehouse, a
cycle count covers a subset, and a blind count hides the system quantity from
the counter while counting.

Creating and running a count:

1. Select **New stock count**.
2. Choose the warehouse. Choosing **All warehouses** creates one draft count per
   accessible active warehouse; location scopes are not available in that mode.
3. Choose the count type and enter a clear scope description.
4. Optionally set quantity and value tolerances. A variance breaches tolerance
   when either the absolute quantity or absolute value exceeds the limit.
5. Add scope rows. A scope can filter by location, category, item, and whether
   zero balances are included. Multiple scope rows are combined with OR; a
   blank scope covers the whole warehouse.
6. Save the draft, then **Start**. Starting freezes the expected quantity for
   every item/location/batch/serial in scope and records a ledger watermark.
   Items with no balance can be included at zero when **Include zero balances**
   is selected.
7. Record counted quantities:
   - manually, line by line, or
   - by uploading a count sheet with `item_code`, `batch_number`,
     `counted_quantity`, and `notes`.
8. When counts are saved, the count moves to variance review. Blind counts do
   not reveal expected quantities or variances while counting.
9. Record a **Recount** for any line that needs a second physical check. The
   recount keeps its own counter, timestamp, and notes.
10. Analyse variances. The system classifies gains, losses, misplacements, and
    recording errors, calculates values, and flags tolerance breaches.
11. **Create adjustments** for open variances. This creates one adjustment per
    variance and submits it. You cannot adjust a count you scheduled or counted
    unless you hold the workflow override permission.
12. Approve and post the count adjustments. A human approval posts the
    adjustment automatically; system-approved or below-threshold adjustments
    are posted manually.
13. **Prepare reconciliation**. This creates a reconciliation statement that
    proves snapshot + post-snapshot movements + posted adjustments = current
    ledger. The preparer cannot approve their own statement.
14. Approve and post the reconciliation.
15. **Complete** the count. Completion requires every count adjustment to be
    posted and the reconciliation to be posted.
16. A count can be cancelled while it is open. A count with posted adjustments
    cannot be cancelled until those adjustments are reversed.

Count work can also be performed in the mobile app. See section 12.

### 9.3 Stock reconciliations

**Inventory Control > Reconciliations**

The reconciliation list shows prepared statements and their status. Open a
statement to review the snapshot quantity, movements since the snapshot, posted
adjustments, final quantity, current system quantity, and difference. The
difference must be zero for a clean reconciliation. Only draft statements can
be recalculated; approval, posting, and completion follow the permissions in the
matrix.

## 10. Approvals

### 10.1 My approvals

**Approvals > My Approvals**

This is your work queue. It shows requests assigned to you directly or through
one of your roles, plus requests delegated to you.

1. Open a request to see the document summary, stage, requester, amounts, and
   line details.
2. Review the document and any earlier comments.
3. Choose an action:
   - **Approve** to approve the current stage.
   - **Reject** to stop the request.
   - **Return for correction** to send it back to the requester.
   - **Delegate** to pass your pending actions to another user for a period.
   - **Cancel** to withdraw the request, when allowed.
4. Add a comment where required. The action, actor, stage, comment, IP address,
   and timestamp are recorded permanently.

Approval stages can be sequential or parallel. A stage may require one
approver or a number of approvals. Conditions can restrict a stage by amount,
organization, category, warehouse, project, or other document attributes.
Approval stages are configuration, not code.

### 10.2 History

**Approvals > History** shows completed and cancelled requests with their full
action history. Use it to answer audit questions about who approved what and
when.

### 10.3 Delegations

**Approvals > Delegations**

1. Select **New delegation**.
2. Choose the delegate, optional document type, start and end dates, and a
   reason.
3. Save. During the period, the delegate receives the delegator's pending
   actions.
4. Delegations expire automatically. You can end an active delegation early
   where the screen allows it.

### 10.4 Workflows

**Approvals > Workflows** is an administrative screen. It lists approval flows
by document type, shows whether they are active, and opens the stage designer.
Most users only need to know that the buttons they see follow the active flow.
Administrators should read [17 - Administration Guide](17-administration-guide.md).

## 11. Reports

**Reports > Report Centre** groups reports into Inventory, Procurement,
Warehouse, Project, and Audit.

| Report | What it shows |
|--------|---------------|
| Inventory valuation | On-hand quantity and value by warehouse and item, with reserved quantity and average cost. |
| Stock movement summary | Inbound and outbound quantity and value by movement type for a date range. |
| Slow and non-moving stock | Positive balances with no outbound movement inside the selected window. |
| Expiring and expired stock | Batch balances that are expired or reach expiry inside the selected window. |
| Ledger reconciliation | Compares balances with the append-only ledger and highlights differences. |
| Purchase order register | Purchase orders with supplier, status, order date, delivery warehouse, currency, and total. |
| Supplier spend | Committed purchase value grouped by supplier for a date range. |
| Warehouse utilisation | Items, on-hand, reserved, available, and value by warehouse. |
| Warehouse throughput | Inbound and outbound quantity and value posted per warehouse. |
| Project consumption | Posted issue value and quantity by project and item. |
| Activity audit trail | Append-only activity log filtered by module, event, subject, and date. |
| Approval performance | Approval counts and ageing by document type and status. |

Using a report:

1. Choose a report group, then a report.
2. Set the filters. Common filters are date range, warehouse, item, category,
   supplier, project, status, and search. Analysis reports also accept a
   slow-moving window or expiry window.
3. Review the summary cards and table. Long tables are paginated.
4. Use **Export** to download the current filtered result as CSV, Excel, or
   PDF, if you have the export permission for that report group.

Exports are limited to a configurable number of rows (50,000 by default). Data
scope is applied to exports exactly as it is to the screen, so you cannot export
warehouses or projects you cannot see.

## 12. Mobile companion app

The Expo/React Native app is intended for physical inventory work on a phone or
tablet: counting items after a count has been scheduled in the web application,
and running distribution documents without a desktop.

### 12.1 Before you start

- Ask your administrator for the app or the Expo project link.
- Your account must be active and email verified.
- Your account needs stock-count view and count permissions for the warehouse.
- The device must be able to reach the Laravel server. The API base URL ends in
  `/api/v1` and is configured when the app is built or started.

### 12.2 Signing in and counting

1. Open the app and sign in with your IMS email and password.
2. The count list shows counts you may view, with search, status filter,
   pull-to-refresh, and infinite scroll.
3. Open a draft count and select **Start stock count**. The server captures the
   snapshot and moves the count to counting. If the scope is empty, the app
   shows the reason returned by the server.
4. Search for an item by name or code. The item list loads on demand and is
   paged, so large counts stay responsive.
5. Enter the physical quantity and optional notes. Several edits can be saved
   in one request.
6. Negative quantities and more than four decimal places are rejected. The app
   does not write to the database directly; every save goes through the same
   stocktaking service and policy checks as the web application.
7. Blind counts return no expected quantity to the device, so the system
   quantity and variance are never exposed while counting.
8. The app is online-only. It does not queue counts offline; if the connection
   drops, retry when the server is reachable.

The app signs out by revoking its token. Tokens expire after 30 days.

### 12.3 Documents workspace

The **Documents** tab opens a hub for material requisitions, stock issues, stock
transfers, and material returns. Each module has a searchable list with status
filters, a create form where you are permitted to create, and a detail screen
that only shows actions the server allows for your role and the document state.

- **Material requisitions** — choose the department, destination warehouse,
  purpose, priority, and optional required-by date, cost centre, and project.
  Add catalog lines and quantities, save the draft, submit it for approval, and
  reserve stock once approved. Reserved requisitions offer **Create stock
  issue**.
- **Stock issues** — pick a requisition with an open reservation, key the
  quantity per reserved line, and post it. Posted issues can be acknowledged by
  the recipient, reversed with a reason, or followed by a material return.
- **Stock transfers** — choose the source and destination warehouses and add
  lines. After approval, dispatch quantities (select a batch for batch-tracked
  items), then receive the dispatch and record received, damaged, and missing
  quantities. Pending variances are resolved with a write-off, return to source,
  carrier claim, or replacement.
- **Material returns** — select a posted stock issue, load its returnable
  lines, and enter returned quantities, condition, and batch where required.
  Inspectors then assess each line with a condition, disposition, accepted and
  rejected quantities, and findings. Accepted quantities post back to stock or
  quarantine according to the disposition.

All transitions follow the same approval, reservation, posting, and permission
rules as the web application. If an action is rejected, the server message is
shown and your input is kept so you can correct it.

## 13. Administration and support

The following screens are visible only to administrators:

- **Administration > Users**: create and edit users, assign roles and warehouse
  access, change status, and deactivate accounts.
- **Administration > Roles**: view roles and their permissions, and create or
  edit custom roles.
- **Administration > Document Sequences**: control the next number, prefix
  padding, and yearly reset policy for each document type.
- **Administration > Settings**: company details, inventory defaults, security
  switches, document settings, and mail/SMTP configuration.
- **Administration > Activity Log**: search the audit trail by module, event,
  user, subject, and date.

See [17 - Administration Guide](17-administration-guide.md) for procedures.

## 14. Troubleshooting

| Symptom | Likely cause and action |
|---------|-------------------------|
| Sign-in says the account is not active | The account is suspended or inactive. Ask an administrator to reactivate it. |
| A module is missing from the sidebar | Your role lacks the view permission. Ask an administrator; do not try to bypass the URL. |
| A workflow button is missing | The document is in the wrong state or you lack the action permission. Check the status and the permission matrix. |
| A document cannot be edited | Only drafts are editable. Use return for correction, cancellation, reversal, or a new revision. |
| Stock cannot be issued | The quantity exceeds available or reserved stock, the requisition is not approved, or the reservation has expired. |
| A GRN cannot be posted | The SRA is not verified or inspected, or an inspection is still pending. |
| A count cannot be completed | Adjustments are not all posted, or the reconciliation is not posted. |
| An import reports row errors | Fix the listed rows and upload again. Valid rows in the same file are still imported. |
| Email notifications do not arrive | Mail is disabled or SMTP is not configured. Ask an administrator to test the mail settings. |
| The mobile app cannot reach the server | Check the API URL, the device network, and that Laravel is reachable from the device. |

## 15. Related documents

- [11 - Role and Permission Matrix](11-permission-matrix.md)
- [12 - UI Navigation and Screens](12-ui-navigation-and-screens.md)
- [14 - System Test Cases and Flow](14-system-test-cases-and-flow.md)
- [15 - Mobile Companion App](15-mobile-stock-count.md)
- [17 - Administration Guide](17-administration-guide.md)
- [18 - Data Import Reference](18-data-import-reference.md)
- [22 - Glossary](22-glossary.md)

# 17 - Administration Guide

This guide is for system administrators who configure and run the Procurement
and Inventory Management System (PIMS/IMS). It covers first-time setup, users,
roles, organization data, warehouses, catalog governance, document numbering,
system settings, mail, approval workflows, and the audit trail.

- For day-to-day screens, see [16 - User Guide](16-user-guide.md).
- For the full permission catalogue, see [11 - Role and Permission Matrix](11-permission-matrix.md).
- For deployment, backups, and scheduled jobs, see [20 - Operations Runbook](20-operations-runbook.md).
- For the exact seeded accounts and passwords, see section 3.6.

## 1. Administrator roles

| Role | Purpose |
|------|---------|
| Super Administrator | Holds every permission. Intended for the platform owner and break-glass access. Can manage system roles and settings. |
| System Administrator | Manages users, roles, settings, sequences, approval flows, and configuration. Holds all view permissions and can act on approvals. |
| Executive | Read-only visibility across the organization plus approvals. Useful for oversight without data-entry duties. |
| Auditor | Read-only access to all records, the audit trail, and report exports, plus approve-only authority over pending approval requests. Cannot transact or reject/return requests. |

Operational roles such as Inventory Officer, Store Officer, Procurement
Manager, Procurement Officer, Quality Inspector, Project Manager, and
Department Requester are described in the permission matrix. Only a Super
Administrator can grant the system roles (Super Administrator, System
Administrator, Executive, Auditor) to another user.

## 2. First-time setup checklist

Perform these steps once on a new installation, in order:

1. Confirm the application is installed and the database is migrated and seeded.
2. Sign in as the seeded Super Administrator and change its password.
3. Open **Administration > Settings** and set the company name, company code,
   and security policy.
4. Configure mail/SMTP and send a test message.
5. Open **Organization** and review or create business units, departments, cost
   centres, and projects.
6. Open **Warehouses** and review or create warehouses, locations, and bins.
7. Open **Catalog** and review units of measure, categories, and items, or import
   them from a spreadsheet.
8. Open **Suppliers** and create the supplier records you will trade with.
9. Review **Administration > Document Sequences** for every document type.
10. Review **Approvals > Workflows** and confirm each document type has an
    active flow, stages, assignments, and escalation.
11. Create the real user accounts, assign roles and warehouse access, then
    deactivate or change the passwords of seeded demo accounts.
12. Run a small end-to-end test: requisition, approval, order, receipt, GRN
    posting, issue, and a stock count.

## 3. User administration

### 3.1 The user list

**Administration > Users** lists accounts with search by name, email, employee
number, or job title, plus filters for status and role.

Each row shows name, email, employee number, job title, department, roles,
status, and last login. Row actions open the user or edit it.

### 3.2 Creating a user

1. Select **New user**.
2. Enter name, email, optional employee number, phone, job title, department,
   and cost centre.
3. Set an initial password of at least 8 characters, or leave it blank to have
   a random password generated. If you leave it blank, communicate a reset path
   to the user; the random password is not displayed.
4. Choose a status. **Active** is required to sign in.
5. Assign one or more roles.
6. Grant warehouse access. An administrator can only grant access to
   warehouses they themselves are assigned to, unless they hold global access.
7. Save.

Email addresses and employee numbers are unique. The user receives an in-app
notification when roles, warehouse access, or status change.

### 3.3 Editing a user

Open the user and edit the same fields. Notes:

- Changing the password replaces the current password immediately.
- Removing a role takes effect on the next request.
- You cannot deactivate your own account.
- A Super Administrator cannot remove their own Super Administrator role.
- Warehouse access is synchronized to the selected list; unticked warehouses
  are revoked.

### 3.4 Account statuses

| Status | Meaning |
|--------|---------|
| Active | The account can sign in and use the application and mobile API. |
| Suspended | Sign-in is refused until an administrator reactivates the account. |
| Inactive | The account is retired. Use this instead of deleting users so history stays intact. |

Status changes are recorded in the audit trail and notified to the user.

### 3.5 Passwords and sessions

- Passwords are hashed; administrators can set a new password but cannot read
  the current one.
- Users can change their own password from **My Profile**.
- **Forgot password** sends a reset link when mail is configured. If mail is
  not available, an administrator sets a new password on the user record.
- The idle session timeout is controlled by
  `security.session_timeout_minutes` (default 30 minutes).
- The mobile app uses API tokens that expire after 30 days and can be revoked
  by signing out.

### 3.6 Seeded demo accounts

Running the database seeders creates the following accounts. All use the
password `password`. These are demonstration accounts: change or deactivate
them before production use.

| Email | Name | Role | Warehouse access |
|-------|------|------|------------------|
| admin@jedplc.com | Super Administrator | Super Administrator | Global |
| sysadmin@jedplc.com | System Administrator | System Administrator | Global |
| executive@jedplc.com | Chief Operating Officer | Executive | Global |
| procurement.manager@jedplc.com | Procurement Manager | Procurement Manager | JO-REGIONAL-STORE (view) |
| procurement.officer@jedplc.com | Procurement Officer | Procurement Officer | JO-REGIONAL-STORE (view) |
| inventory.officer@jedplc.com | JEDC Inventory Officer | Inventory Officer | CENTRAL-STORE-JEDC (manage) |
| store.officer@jedplc.com | Tudun Wada Store Officer | Store Officer | TW-JO-STORE (operate) |
| jos.manager@jedplc.com | Jos Metro Inventory Officer | Inventory Officer | JO-REGIONAL-STORE (manage) |
| quality.inspector@jedplc.com | Quality Inspector | Quality Inspector | TW-JO-STORE (operate) |
| project.manager@jedplc.com | Jos Metro Project Manager | Project Manager | None (project scope) |
| requester@jedplc.com | Technical Requester | Department Requester | None |
| auditor@jedplc.com | Internal Auditor | Auditor | Global (read-only + approvals) |

## 4. Roles and permissions

### 4.1 How authorization works

- Every action is guarded by a permission. Screens, buttons, API endpoints, and
  workflow actions all check the same permission names.
- Permissions are grouped by module: System, Administration, Organization,
  Warehouse, Catalog, Supplier, Procurement, Receiving, Inventory,
  Stocktaking, Distribution, Reporting, and Workflow.
- Roles bundle permissions. A user can hold several roles; permissions are
  additive.
- Warehouse access is separate from permissions. A user with an inventory
  permission still only sees the warehouses they are granted, unless they hold
  global access through a system role.
- `system.access.all` grants global warehouse and project access to read-only
  system roles.

### 4.2 Built-in roles

The seeder creates these roles and assigns their permissions:

- Super Administrator (all permissions)
- System Administrator
- Executive
- Auditor
- Procurement Manager
- Procurement Officer
- Inventory Officer
- Store Officer
- Quality Inspector
- Project Manager
- Department Requester

The exact permission list per role is maintained in
[11 - Role and Permission Matrix](11-permission-matrix.md).

### 4.3 Creating and editing roles

**Administration > Roles**

1. Select **New role** or open an existing role.
2. Enter a name.
3. Tick permissions by group. Use the group headings to select related
   permissions; the screen lists every available permission.
4. Save.

Role names are unique. Deleting a role removes it from all users. System roles
are protected from changes that would lock out administration, and only a
Super Administrator can grant them.

### 4.4 Access review

Perform a quarterly review:

1. Export or read the user list and confirm every active account is still
   needed.
2. Check each user's roles against their job.
3. Check warehouse access, especially manage-level grants.
4. Check for unused accounts and deactivate them.
5. Review the audit trail for unusual permission or role changes.
6. Review approval delegations and remove any that are no longer valid.

## 5. Organization data

### 5.1 Business units

**Organization > Business Units**

Fields: unique code, name, description, active flag. Business units group
projects, warehouses, and documents. Deactivate rather than delete when a unit
is no longer used, because historical documents reference it.

### 5.2 Departments

**Organization > Departments**

Fields: unique code, name, description, active flag. Departments own
requisitions, cost centres, projects, and users. Required when creating a
purchase or material requisition.

### 5.3 Cost centres

**Organization > Cost Centres**

Fields: unique code, name, optional department, description, active flag. Cost
centres drive budget and consumption reporting. Prefer one cost centre per
budget holder.

### 5.4 Projects

**Organization > Projects**

Fields: unique code, name, department, cost centre, manager, description,
start and end dates, status, budget amount, currency, active flag.

- Add project members from the project record. Members see project-scoped
  reports and can raise project requisitions.
- Project managers can update their projects and manage members if they hold
  the matching permissions.
- Set realistic start and end dates; reports filter on them.

## 6. Warehouses, locations, and bins

### 6.1 Warehouses

**Warehouses**

Fields: business unit, unique code, name, type, address, contact details,
manager, active flag. Warehouse type influences reporting and operational
conventions (for example central store, regional store, project store,
quarantine).

Deactivate a warehouse only when no stock or open documents remain, otherwise
operational screens may show it as unavailable.

### 6.2 Locations and bins

Open a warehouse and use the **Locations** and **Bins** sections.

- A location represents a physical area such as receiving, main store,
  quarantine, in-transit, or scrap.
- A bin is a storage position inside a location. Bin codes are unique within
  the warehouse.
- Cycles, receipts, issues, and counts reference locations and bins. Create
  them before stock arrives.

### 6.3 Warehouse access

Open a warehouse and use the **Access** section, or edit a user and tick
warehouses.

| Access level | Typical use |
|--------------|-------------|
| View | See balances, transactions, and documents for the warehouse. |
| Operate | Perform receiving, issuing, transfers, and counts. |
| Approve | Approve warehouse-level documents. |
| Manage | Administer locations, bins, access, and warehouse setup. |

Users with a system role that includes global access see every warehouse. An
administrator can only grant warehouses they can see themselves.

## 7. Catalog governance

### 7.1 Units of measure

**Catalog > Units of Measure**

Fields: unique code, name, type, decimal places. The decimal places setting
controls quantity precision. Codes are immutable after creation. A unit used by
an item cannot be deleted or deactivated while active items use it.

### 7.2 Categories

**Catalog > Categories**

- Categories can nest up to five levels.
- Fields: unique code, name, GL code (auto-generated from `2400001` when
  blank), parent, description, batch tracking, serial tracking,
  quality-inspection requirement, active flag.
- A category cannot be its own parent or be moved under a descendant.
- A category with active items cannot be deactivated.
- A category with subcategories or items cannot be deleted.
- Category defaults are applied to new items and influence inspections and
  stock handling.

### 7.3 Items

**Catalog > Items**

Item codes are the system's primary reference and are immutable once created.
Items support:

- classification: category, item class, brand, model, manufacturer part number,
- stock policy: minimum, maximum, reorder level, reorder quantity,
- valuation: standard cost and valuation method,
- tracking: none, batch, serial, or batch and serial,
- inspection requirement and shelf life,
- specifications and alternate units,
- batches and serial numbers.

Governance rules:

- Do not change tracking type after batches or serials exist.
- Do not reuse an item code for a different product. Create a new item and
  deactivate the old one.
- Keep reorder levels current; they drive low-stock alerts.
- Use **Import** to bulk create or update by code. See
  [18 - Data Import Reference](18-data-import-reference.md).

### 7.4 Supplier master data

**Suppliers**

Fields: unique code, name, legal name, tax identification number, registration
number, email, phone, website, address, contact person, notes, status.

- Supplier approval requires the supplier approve permission and cannot be
  performed by the creator when self-approval prevention is enabled.
- Inactive or unapproved suppliers should not be used on new sourcing
  documents.
- Keep contact and tax data accurate because it appears on purchase orders.

## 8. Document sequences

**Administration > Document Sequences**

Each document type has one sequence row with prefix, year, next number, padding,
and reset policy.

| Setting | Meaning |
|---------|---------|
| Prefix | Short letter code prepended to the number, for example PR or GRN. |
| Year | The sequence year currently in use. |
| Next number | The next integer to allocate. |
| Padding | Zero-padding width, default 5. `1` becomes `00001`. |
| Reset policy | `yearly` starts again at 1 each year; `never` continues indefinitely. |

Rules and cautions:

- Numbers are allocated inside a transaction, so concurrent requests cannot
  receive the same number.
- Do not set the next number backwards to an already used value; that creates
  duplicate document numbers.
- Changing padding does not renumber existing documents.
- A yearly reset creates a new year row automatically; the global
  `documents.reset_yearly` setting provides the default.
- Keep prefixes stable across the year so users and auditors can recognise
  documents. The default prefixes are PR, RFQ, QT, QE, PO, SRA, DV, QI, GRN,
  MR, SIV, TRF, TRD, TRR, ADJ, CNT, REC, RET, SRT, STX, RES.

## 9. System settings

**Administration > Settings** groups configuration by section. Encrypted
values such as the SMTP password are never shown; leave the field blank to keep
the current value.

### 9.1 General

| Setting | Default | Notes |
|---------|---------|-------|
| company.name | Demo Electricity Distribution Company | Legal name on documents and reports. |
| company.code | DISCO | Short code used in generated document numbers. |

### 9.2 Inventory

| Setting | Default | Notes |
|---------|---------|-------|
| inventory.allow_negative_stock | 0 | Leave disabled. Negative stock is blocked by the posting engine. |
| inventory.default_valuation_method | weighted_average | Default method applied to new items. |
| inventory.low_stock_notification | 1 | Raise an alert when an outbound movement takes stock to or below reorder level. |

### 9.3 Security

| Setting | Default | Notes |
|---------|---------|-------|
| security.prevent_self_approval | 1 | Stops a user approving a record they created. |
| security.session_timeout_minutes | 30 | Idle session timeout. |

Keep self-approval prevention enabled. Disabling it weakens segregation of
duties and is recorded only through configuration changes.

### 9.4 Documents

| Setting | Default | Notes |
|---------|---------|-------|
| documents.reset_yearly | 1 | Default reset policy for sequences. |

### 9.5 Mail

| Setting | Default | Notes |
|---------|---------|-------|
| mail.enabled | 0 | Master switch for outbound email. |
| mail.host | blank | SMTP hostname. |
| mail.port | 587 | 587 for TLS, 465 for SSL. |
| mail.username | blank | SMTP username. |
| mail.password | blank | Stored encrypted; blank keeps the current value. |
| mail.encryption | tls | `tls`, `ssl`, or `none`. |
| mail.from_address | no-reply@example.com | Sender address. |
| mail.from_name | application name | Sender name. |

Mail is disabled by default. In-app notifications still work when mail is off.
Use the **Send test email** action on the settings screen and enter a recipient
to verify delivery.

### 9.6 Configuration files

Some behaviour is controlled by environment and configuration files rather
than the settings screen:

| Setting | Default | Where |
|---------|---------|-------|
| Adjustment approval threshold | 1000.00 | `INVENTORY_ADJUSTMENT_APPROVAL_THRESHOLD` in `config/inventory.php` |
| Count tolerance quantity | 0.0000 | `INVENTORY_COUNT_TOLERANCE_QUANTITY` |
| Count tolerance value | 0.00 | `INVENTORY_COUNT_TOLERANCE_VALUE` |
| Allow unsourced purchase orders | false | `config/procurement.php` |
| Report export row limit | 50000 | `config/reports.php` |
| Slow-moving window | 90 days | `config/reports.php` |
| Expiry warning window | 90 days | `config/reports.php` |

Changing these requires a configuration edit and cache clear, not just a
setting update. Record the change and reason.

## 10. Approval workflow administration

### 10.1 Concepts

- A **flow** belongs to one document type. Only one active flow per document
  type is allowed.
- A flow has ordered **stages**. Stages run sequentially; within a stage,
  approvers can act in parallel depending on the approval mode.
- Each stage has **assignments**: a role, a specific user, or another supported
  assignee type.
- Each stage can have **conditions** that decide whether it applies, for
  example amount, department, project, category, or warehouse.
- Stage settings include required approvals, SLA hours, amount range,
  self-approval prevention, final-stage flag, and escalation target.

### 10.2 Approvable document types

The configured document types are:

- `purchase_requisition`
- `purchase_order`
- `quotation_evaluation`
- `purchase_order_amendment`
- `material_requisition`
- `stock_transfer`
- `stock_adjustment`

The wiring is defined in `config/approvals.php`. Adding a new approvable type
is a code change, not a UI operation.

### 10.3 Creating or editing a flow

**Approvals > Workflows**

1. Select **New workflow**, or open an existing flow.
2. Choose the document type. The form refuses a second flow for a type that
   already has one.
3. Enter a name and description, and set active.
4. Add stages in order. For each stage:
   - name it clearly, for example "Procurement manager review",
   - choose the approval mode,
   - set the number of required approvals,
   - set an optional SLA in hours,
   - set optional minimum and maximum amounts,
   - decide whether self-approval is prevented,
   - mark the final stage,
   - choose an escalation role or user,
   - add one or more assignments.
5. Add conditions where a stage should only apply to some documents. Conditions
   use a field, an operator, a value, and a logical group so several conditions
   can be combined.
6. Save. Existing in-flight requests keep the version they started with; new
   submissions use the new configuration.

### 10.4 Approval modes and conditions

Approval modes control how many approvers must act. The available modes are
defined by the `ApprovalMode` enum, for example any-one and all. Conditions use
the `ApprovalConditionOperator` enum and support equality, comparison, list
membership, and range-style operators. Use conditions sparingly: every
condition narrows when a stage applies and makes the flow harder to reason
about.

### 10.5 Escalation and expiry

- Stages with an SLA are escalated by the scheduled `EscalateOverdueApprovals`
  job, which runs hourly.
- Pending requests are expired by `ExpireApprovalRequests` every 30 minutes.
- Delegations expire daily.
- Assign an escalation role or user for time-critical flows so overdue
  approvals do not stall.

### 10.6 Delegations

**Approvals > Delegations** lets a user hand their pending approval actions to
another user for a period. Administrators can review active delegations and
ask users to end ones that are no longer appropriate. A delegation records the
delegator, delegate, optional document type, start and end dates, and reason.

## 11. Audit trail

**Administration > Activity Log**

The activity log is append-only and records who changed what and when. It
supports search and filters for module/log name, event, subject type, user
(causer), and date range.

What is recorded:

- master data changes to items, categories, suppliers, warehouses, and
  organization records,
- document lifecycle events,
- approval actions with comments,
- user, role, and status changes,
- configuration changes.

What is not recorded as an edit: posted ledger rows. Corrections use reversing
or compensating documents, which are themselves logged. Use the audit trail
together with the approval history and ledger when investigating a
discrepancy. Auditor and Executive roles can read the log without changing
anything.

## 12. Data maintenance

- Prefer deactivation over deletion for master data referenced by history.
- Items, categories, suppliers, and warehouses use soft deletes where
  supported; deleted records can be restored by a developer or administrator
  with database access.
- Never delete a posted transaction, GRN, issue, adjustment, or transfer.
  Reverse it through the application.
- When correcting master data, change the current record and let history keep
  the old values. Do not renumber codes.
- Run the reconciliation report regularly to compare balances with the ledger.

## 13. Administrative troubleshooting

| Symptom | Cause and action |
|---------|------------------|
| A user can sign in but sees no modules | The account has no roles. Assign a role. |
| A user cannot see a warehouse | Warehouse access is missing or revoked. Grant access, or check global access. |
| A role cannot be granted | Only a Super Administrator can grant system roles. |
| A user cannot be deactivated | You cannot deactivate your own account. Ask another administrator. |
| A document has no approval flow | No active flow exists for that document type, or the flow has no stages. Configure it. |
| Approvals never move | The stage has no assignees, the assignee is inactive, or conditions exclude the document. Check the flow and the request history. |
| Mail is not delivered | Mail is disabled, SMTP is wrong, or the from address is rejected. Use the test email and check logs. |
| Document numbers are duplicated | The next number was moved backwards. Fix the sequence and investigate affected documents. |
| An import creates duplicate items | Codes are matched exactly. Clean the file and re-import; duplicates inside a file are skipped. |
| Audit log is empty for a change | The change bypassed the application, for example a direct database edit. Investigate. |

## 14. Related documents

- [11 - Role and Permission Matrix](11-permission-matrix.md)
- [12 - UI Navigation and Screens](12-ui-navigation-and-screens.md)
- [16 - User Guide](16-user-guide.md)
- [18 - Data Import Reference](18-data-import-reference.md)
- [19 - API Reference](19-api-reference.md)
- [20 - Operations Runbook](20-operations-runbook.md)
- [22 - Glossary](22-glossary.md)

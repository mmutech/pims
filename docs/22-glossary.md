# 22 - Glossary

> Audience: everyone using, supporting, or extending the IMS.
> Terms are grouped by domain; each entry is a short working definition, not a
> full specification. Canonical details live in the numbered design documents,
> especially [03 - Database Schema](03-database-schema.md),
> [07 - Enums](07-enums.md), and [09 - Inventory Posting Engine](09-inventory-posting-engine-spec.md).

## 1. Platform and access terms

| Term | Definition |
|------|------------|
| **Activitylog** | Append-only audit trail recording who changed what and when, including document transitions. Visible under **Administration > Activity Log**. |
| **Approval engine** | Configurable, data-driven workflow that routes documents through stages, assignees, conditions, delegations, and escalation. It is shared by procurement, receiving, distribution, and stocktaking. |
| **Approval flow** | A named configuration of stages and rules for one document type. Flows are versioned through runtime snapshots so in-flight documents keep their original route. |
| **Approval stage** | One step in a flow, with a mode (sequential, parallel, any one, all), assignee rule, conditions, and deadlines. |
| **Assignee** | The user, role, permission, or manager expected to act at a stage. |
| **Delegation** | A time-bounded handover of approval authority from one user to another. Expired delegations are cleared by a scheduled command. |
| **Escalation** | Raising an overdue approval stage to a higher authority or notifying responsible users after its deadline. |
| **Segregation of duties** | Rules that prevent one person from controlling incompatible steps, for example creating and posting the same adjustment, or counting and approving the resulting variance. |
| **Role** | A named bundle of permissions (for example Inventory Officer, Store Officer, Auditor). A user may hold more than one role. |
| **Permission** | A single named capability checked by policies (for example `catalog.items.create`). The catalogue is defined in `App\Support\Permissions`. |
| **Policy** | Laravel authorization class that answers whether a user may view, create, update, approve, post, reverse, or cancel a model. Services re-check critical rules. |
| **Warehouse access level** | Per-user grant on a warehouse: `view`, `operate`, `approve`, or `manage`. Warehouse scope is enforced in policies and again in services. |
| **Organization scope** | Restriction of data and actions by business unit, department, cost center, or warehouse. |
| **System setting** | Runtime configuration stored in `system_settings` and edited in **Administration > Settings** (document numbering, low-stock alerts, negative-stock policy, SMTP). Not the same as `.env`. |
| **Document sequence** | Counter that produces human-readable document numbers with a prefix, padded sequence, and yearly reset policy. |
| **Outbox** | Finance-integration-ready queue of accounting-relevant events. The IMS does not implement a general ledger. |

## 2. Catalog terms

| Term | Definition |
|------|------------|
| **Item** | A stockable or purchasable material in the item master. Identified by an immutable code, normally `NIV-0001` upward when generated. |
| **Item class** | Free-text classification carried on the item itself (for example `STOCK`, `CAPITAL`, `CONSUMABLE`). It is no longer inherited from the category. |
| **Category** | Hierarchical classification of items with an optional parent and a GL code. |
| **GL code** | General-ledger code associated with a category, auto-generated from `2400001` when omitted and inherited by items for reporting. |
| **Unit of measure (UOM)** | Measurement unit such as EA, M, KG, or L. Each item has one base unit. |
| **Item unit** | Alternate unit for an item with a conversion factor. The base unit is fixed and cannot be removed. |
| **Specification** | Technical attribute of an item (for example voltage, size, material) with an optional unit. |
| **Tracking type** | Whether an item is untracked (`none`), batch-tracked, serial-tracked, or both. It cannot change once batches or serials exist. |
| **Batch** | A production or purchase lot with optional manufacture date, expiry date, and supplier. |
| **Serial number** | A unique instance identifier for a serial-tracked item, optionally linked to a batch and warehouse. |
| **Valuation method** | Costing method for an item: `weighted_average` or `fifo`. |
| **Standard cost** | Reference unit cost used for valuation when no receipt layer exists and for reporting. |
| **Reorder level / reorder quantity** | Threshold that triggers replenishment and the suggested quantity to order. |
| **Minimum / maximum stock** | Policy bounds used in stock alerts and reporting. |
| **Shelf life** | Permitted storage duration in days, used for expiry reporting and receiving checks. |
| **Catalog import** | Spreadsheet upload for categories or items. Rows are matched by code: existing codes update, new codes create, and blank cells keep current values. |

## 3. Procurement terms

| Term | Definition |
|------|------------|
| **Purchase requisition (PR)** | Internal request to procure items, approved at line level where configured. |
| **Request for quotation (RFQ)** | Invitation to selected suppliers to quote for RFQ lines. |
| **Supplier quotation (QT)** | A supplier's priced response to an RFQ. |
| **Quotation evaluation (QE)** | Weighted scoring of supplier quotations to select a winner. |
| **Purchase order (PO)** | Commitment to a supplier for goods or services, created from an evaluated quotation or, when enabled, without one. |
| **PO amendment** | Numbered change to an issued purchase order, with its own approval and revision history. |
| **Unsourced order** | Purchase order created without an evaluated quotation. Blocked by default; enabling it requires `PROCUREMENT_ALLOW_UNSOURCED_ORDERS=true` and compensating controls. |
| **Supplier** | External vendor master record with contacts, tax details, status, and eligibility for procurement. |

## 4. Receiving and quality terms

| Term | Definition |
|------|------------|
| **Store receipt advice (SRA)** | Notice that goods have arrived at the store and are ready for verification. |
| **Delivery verification (DV)** | Comparison of delivered goods and documents against the PO and SRA, including quantities and delivery condition. |
| **Quality inspection (QI)** | Inspection of received goods, producing findings and a result (accepted, rejected, quarantined, partially accepted). |
| **Inspection gate** | Rule that a GRN cannot be posted until required inspections are complete and accepted quantities are known. |
| **Goods received note (GRN)** | Document that posts accepted receipts into stock. Posting is idempotent and goes through the inventory posting service. |
| **Supplier return (SRT)** | Return of rejected, excess, or faulty goods to the supplier; may reference a GRN. |
| **Accepted / rejected / quarantined** | Dispositions of received quantity. Only accepted quantity can become available stock. |
| **Discrepancy** | Difference between advised, delivered, inspected, or ordered quantity, resolved before or during GRN posting. |

## 5. Inventory terms

| Term | Definition |
|------|------------|
| **Stock ledger** | Append-only record of every stock movement. It is the source of truth; rows are never edited or deleted. |
| **Stock transaction** | A balanced header-and-line record that groups ledger entries for one business event (receipt, issue, transfer, adjustment, and so on). |
| **Stock balance** | Projection of quantity and value per item, warehouse, location, batch, and serial. Updated only by the posting service under row locks. |
| **Stock dimension** | The combination that identifies a balance: item, warehouse, location, batch, serial, and status/condition where applicable. |
| **Inventory posting service** | `App\Domain\Inventory\Services\InventoryPostingService`, the only supported way to move stock. It validates, locks, writes the ledger, and updates balances in one transaction. |
| **Reservation** | A hold on available stock for a future issue or transfer. Reservations can be released, expired, or consumed. |
| **Available stock** | On-hand quantity minus active reservations. Negative available stock is rejected at posting time. |
| **Valuation** | Monetary value of stock using weighted average or FIFO cost layers. |
| **Cost layer** | FIFO layer recording remaining quantity and unit cost from a receipt. |
| **Valuation snapshot** | Daily capture of inventory value used for trend reporting and reconciliation. |
| **Reconciliation** | Scheduled or on-demand comparison of the ledger, balance projections, and reservations to detect drift. |
| **Compensating entry** | Corrective movement that offsets a previous one; the original ledger row is never changed. |
| **In-transit stock** | Stock dispatched on a transfer but not yet received at the destination warehouse. |
| **Negative-stock policy** | System setting that determines whether a posting that would make available stock negative is rejected or allowed with controls. |

## 6. Distribution terms

| Term | Definition |
|------|------------|
| **Material requisition (MR)** | Department or project request to draw stock from a warehouse, subject to approval. |
| **Stock issue (SIV)** | Issue of stock against an approved material requisition. Reserved quantity is enforced. |
| **Acknowledgement** | Recipient confirmation that issued stock was received. Only the recipient may acknowledge. |
| **Backorder** | Unfulfilled requisition line quantity tracked as `open`, later `fulfilled` or `cancelled`. |
| **Stock transfer (TRF)** | Movement between warehouses, using dispatch (TRD) and receipt (TRR) documents and in-transit stock. |
| **Transfer discrepancy** | Difference between dispatched and received quantity, resolved through the supported discrepancy path. |
| **Material return (RET)** | Return of stock from a project or department, with mandatory condition assessment and quarantine routing where required. |
| **Project consumption** | Cost visibility for stock consumed by a project, derived from posted issues and returns. |
| **Material condition** | Condition assessment recorded on returns (for example serviceable, damaged, obsolete) that determines whether stock returns to available inventory. |

## 7. Stocktaking and control terms

| Term | Definition |
|------|------------|
| **Stock count (CNT)** | Physical count exercise over all stock (`full`), a subset (`cycle`), or with expected quantities hidden (`blind`). |
| **Count snapshot** | Frozen expected quantities and ledger watermark captured when counting starts, used to separate pre-count and post-count movements. |
| **Count line** | One item/dimension row in a count, with expected quantity, counted quantity, and variance. |
| **Blind count** | Count where counters cannot see expected quantities. The mobile API also omits them. |
| **Recount** | Second count pass for lines with variance or as required by policy. |
| **Variance** | Difference between counted and expected quantity, valued for review and approval. |
| **Variance review** | Stage where variances are examined and accepted or escalated before adjustment. |
| **Stock adjustment (ADJ)** | Controlled correction of stock quantity or value, with reason (damage, theft, obsolescence, count correction, reclassification, opening balance, system correction). |
| **Adjustment threshold** | Configurable absolute value at or above which an adjustment needs approval (`INVENTORY_ADJUSTMENT_APPROVAL_THRESHOLD`). Zero auto-approves. |
| **Stock reconciliation (REC)** | Approvable statement proving `snapshot + post-snapshot movements + posted adjustments = current ledger`. |
| **Count tolerance** | Configured quantity or value threshold below which a variance may be treated as acceptable. |
| **Ledger watermark** | Ledger position captured at count start; movements after it are excluded from the snapshot comparison. |

## 8. Reporting terms

| Term | Definition |
|------|------------|
| **Report catalogue** | Single definition of every report, its filters, permissions, and columns, used by the report centre and exports. |
| **Report centre** | Screens for running, filtering, and exporting reports. |
| **Data scope** | The warehouses, departments, or projects a report may include for the signed-in user. |
| **Export** | CSV, Excel, or PDF output of a report, limited by `REPORTS_EXPORT_ROW_LIMIT` (default 50,000 rows). |
| **Snapshot** | Persisted daily result of a report used for trend and point-in-time reporting. |
| **Slow-moving / non-moving** | Items with no movement over the configured window (`REPORTS_SLOW_MOVING_DAYS`, default 90). |
| **Expiring stock** | Batch stock expiring within `REPORTS_EXPIRY_DAYS` (default 90). |
| **KPI card** | Dashboard metric, permission-gated and scoped to the user. |
| **Supplier spend** | Procurement report of value ordered or received by supplier over a period. |

## 9. Mobile app terms

| Term | Definition |
|------|------------|
| **Mobile companion app** | Expo SDK 58 / React Native app in `mobile/` for signing in, counting stock, and running material requisitions, stock issues, stock transfers, and material returns. |
| **Documents workspace** | The mobile **Documents** tab that groups the four distribution modules with search, status filters, and permission-aware lifecycle actions. |
| **Bearer token** | Sanctum personal access token issued at mobile login, stored in the device secure store, and sent as `Authorization: Bearer ...`. |
| **Online-only** | The mobile client requires a reachable API; it does not queue counts offline. |
| **Blind-count masking** | API and UI behaviour that withholds expected quantities from counters on blind counts. |

## 10. Document number prefixes

Numbers are `PREFIX-00001` style, five-digit padded, reset yearly by default
(configurable per sequence). The prefix identifies the document type:

| Prefix | Document type |
|--------|---------------|
| PR | Purchase requisition |
| RFQ | Request for quotation |
| QT | Supplier quotation |
| QE | Quotation evaluation |
| PO | Purchase order |
| SRA | Store receipt advice |
| DV | Delivery verification |
| QI | Quality inspection |
| GRN | Goods received note |
| MR | Material requisition |
| SIV | Stock issue |
| TRF | Stock transfer |
| TRD | Stock transfer dispatch |
| TRR | Stock transfer receipt |
| ADJ | Stock adjustment |
| CNT | Stock count |
| REC | Stock reconciliation |
| RET | Material return |
| SRT | Supplier return |
| STX | Stock transaction |
| RES | Stock reservation |

## 11. Status quick reference

Exact enum values and transitions are listed in [07 - Enums](07-enums.md) and
[02 - Business Processes](02-business-processes.md). The most common sets:

| Object | Statuses |
|--------|----------|
| Stock count | `draft`, `counting`, `recount`, `variance_review`, `adjustment_pending`, `completed`, `cancelled` |
| Stock adjustment | `draft`, `pending_approval`, `approved`, `posted`, `reversed`, `cancelled` |
| Stock issue | `draft`, `posted`, `reversed`, `cancelled` |
| Approval request | `pending`, `approved`, `rejected`, `returned`, `cancelled`, `expired` |
| Material backorder | `open`, `fulfilled`, `cancelled` |

When a term here and a design document disagree, the design document and the
code win; update this glossary with the correction.

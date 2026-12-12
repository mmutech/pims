# 18 - Data Import Reference

This reference describes every spreadsheet import in the system: the exact
columns, formats, matching rules, validation, and error handling. Imports use
the same domain services as manual entry, so the same business rules apply.

- Categories and items are imported from **Catalog > Categories** and
  **Catalog > Items**.
- Counted quantities are imported from a stock count record.
- Each screen provides a downloadable template with the correct headings.

## 1. General rules

| Rule | Detail |
|------|--------|
| Accepted files | `.xlsx`, `.csv`, `.txt`. CSV must be comma-separated. |
| Maximum size | 5 MB (5,120 KB). |
| Template | Use the **Download template** action on the screen. It contains the headings plus one sample row. |
| Matching key | Categories and items are matched by `code`. Codes are trimmed and uppercased. |
| Create or update | A code that does not exist is created. An existing code updates that record in place. |
| Soft-deleted records | A matching soft-deleted category or item is restored and then updated. |
| Blank cells | On update, a blank cell keeps the current value. On create, the documented default is used. |
| Duplicate codes in one file | The first occurrence is processed; later occurrences are counted as duplicates and skipped. |
| Row numbering | Error messages use the spreadsheet line number, where row 1 is the heading row. Data starts at row 2. |
| Partial success | Valid rows are imported even when other rows fail. Failures are listed individually. |
| Summary | The screen reports created, updated, duplicate-skipped, and failed row counts. |

Codes and reference lookups are case-insensitive because both the file value
and the stored code are uppercased. Codes are stored uppercase.

## 2. Category import

**Catalog > Categories > Import**

### 2.1 Columns

| Column | Required | Format | Notes |
|--------|----------|--------|-------|
| code | Yes | Text, max 30 | Unique category code. Immutable once created. |
| name | Yes | Text, max 150 | Category name. |
| gl_code | No | Text, max 50 | Unique GL code. Auto-generated sequentially from `2400001` when blank. |
| parent_code | No | Text | Code of the parent category. Blank means top level. |
| description | No | Text | Free text. |
| track_batches | No | Boolean | `1`/`0`, `yes`/`no`, `true`/`false`. Default on create: no. |
| track_serials | No | Boolean | Same format. Default on create: no. |
| requires_quality_inspection | No | Boolean | Same format. Default on create: yes. |
| is_active | No | Boolean | Same format. Default on create: yes. |

### 2.2 Behaviour

- Unknown codes are created as new categories.
- Existing codes are updated. Blank cells keep the current values.
- A blank `gl_code` on create is generated from the next value after
  `2400001`. A supplied GL code must be unique; blank on update keeps the
  current GL code.
- A blank `parent_code` on update keeps the existing parent. There is no
  import value that means "move to top level", so make that change in the UI.
- Parents are resolved in rounds, so a child row may appear above its parent
  within the same file. A parent that never becomes available is reported as
  `Row N: parent category 'X' was not found or forms a cycle.`
- A category cannot be its own parent, cannot be moved under a descendant,
  cannot exceed five levels of nesting, and cannot be deactivated while active
  items exist.

### 2.3 Example

| code | name | gl_code | parent_code | description | track_batches | track_serials | requires_quality_inspection | is_active |
|------|------|---------|-------------|-------------|---------------|---------------|-----------------------------|-----------|
| CAT-CABLES | Cables & Conductors | 2400001 | | Low and medium voltage cables | 0 | 0 | 1 | 1 |
| CAT-CABLES-LV | LV Cables | 2400002 | CAT-CABLES | Below 1 kV | 0 | 0 | 1 | 1 |
| CAT-CABLES-MV | MV Cables | 2400003 | CAT-CABLES | 1 kV to 33 kV | 1 | 0 | 1 | 1 |

## 3. Item import

**Catalog > Items > Import**

### 3.1 Columns

| Column | Required | Format | Notes |
|--------|----------|--------|-------|
| code | No | Text, max 40 | Unique item code. Immutable once created. Leave blank on new rows to generate the next `NIV-` code. |
| name | Yes | Text, max 200 | Item name. |
| category_code | Conditional | Text | Must match an existing, non-deleted category code. Required when creating. Blank on update keeps the current category. |
| item_class | No | Text, max 50 | Free-text classification such as `STOCK`, `CAPITAL`, or `CONSUMABLE`. Blank on update keeps the current class. |
| base_unit_code | Conditional | Text | Must match an existing, non-deleted unit code. Required when creating. Blank on update keeps the current unit. |
| tracking_type | No | Enum | `none`, `batch`, `serial`, `batch_serial`. Default on create: `none`. |
| description | No | Text | Free text. |
| brand | No | Text | Free text. |
| model | No | Text | Free text. |
| manufacturer_part_number | No | Text | Free text. |
| minimum_stock | No | Decimal | Default on create: `0.0000`. Cannot be negative. |
| maximum_stock | No | Decimal | Blank means no maximum. Must be at least the minimum. |
| reorder_level | No | Decimal | Default on create: `0.0000`. Cannot be negative. |
| reorder_quantity | No | Decimal | Default on create: `0.0000`. Cannot be negative. |
| standard_cost | No | Decimal | Default on create: `0.0000`. Cannot be negative. |
| valuation_method | No | Enum | `weighted_average` or `fifo`. Default on create: `weighted_average`. |
| requires_quality_inspection | No | Boolean | Default on create: yes. |
| shelf_life_days | No | Integer | Blank means no shelf life. Cannot be negative. |
| is_active | No | Boolean | Default on create: yes. |

### 3.2 Behaviour

- Item uploads are queued and processed sequentially in batches of up to 500
  rows. Progress and row errors are shown in the upload dialog. A database
  queue worker must be running to process the upload.
- Unknown codes are created. Existing codes are updated in place.
- A blank code always creates a new item with an automatically generated code;
  repeated blank-code rows each create a separate item.
- Blank cells keep current values on update. On create they use the defaults
  shown above.
- On update, existing specifications and alternate units are preserved. The
  import does not change them, because the sheet has no specification or
  unit-conversion columns.
- The category and base unit referenced must currently exist and not be
  soft-deleted. An item cannot be moved to a deleted category.
- Tracking type cannot change once batches or serials exist for the item.
- An item with a matched code is restored from soft delete before update.
- Rows with an unknown `category_code` or `base_unit_code` fail individually.

### 3.3 Example

| code | name | category_code | item_class | base_unit_code | tracking_type | minimum_stock | maximum_stock | reorder_level | reorder_quantity | standard_cost | valuation_method | requires_quality_inspection | shelf_life_days | is_active |
|------|------|---------------|------------|----------------|---------------|---------------|---------------|---------------|------------------|---------------|------------------|-----------------------------|-----------------|-----------|
| NIV-0001 | 11kV Drop-out Fuse | CAT-CABLES-LV | STOCK | EA | none | 10.0000 | 200.0000 | 25.0000 | 50.0000 | 12500.0000 | weighted_average | 1 | | 1 |
| NIV-0002 | 11kV Cable 95mm² | CAT-CABLES-MV | STOCK | M | batch | 100.0000 | | 200.0000 | 500.0000 | 8500.0000 | weighted_average | 1 | 3650 | 1 |

### 3.4 Value formats

- **Decimal** columns accept integers, decimal points, and Excel numeric cells.
  Values are normalized to the fixed quantity or money scale used by the
  system. Do not use thousands separators or currency symbols.
- **Boolean** columns accept `1`, `0`, `true`, `false`, `yes`, `no`, `y`, `n`,
  or a blank.
- **Enum** columns accept the listed lowercase values. Spaces and hyphens are
  converted to underscores before matching, so `Batch Serial` becomes
  `batch_serial`.
- **Integer** columns must be whole numbers.

## 4. Stock count import

**Inventory Control > Stock Counts > open a count > Upload counts**

This import records physical count quantities against the count lines already
created by starting the count. It does not create count lines or change the
count scope.

### 4.1 Columns

| Column | Required | Format | Notes |
|--------|----------|--------|-------|
| item_code | Yes | Text | Must match a count line in this count. Case-insensitive. |
| batch_number | Conditional | Text | Required to disambiguate when the same item appears on multiple batch lines. Case-insensitive. |
| counted_quantity | Yes | Decimal | Cannot be negative. Up to the system quantity scale. |
| notes | No | Text | Free text stored with the count line. |

### 4.2 Behaviour

- Rows are matched to count lines by item code plus batch number. The count
  line identifier is resolved automatically.
- A blank `counted_quantity` skips the row and counts it as skipped.
- Duplicate rows for the same count line keep the last quantity and count one
  duplicate per repeat.
- If a code and batch match more than one line, the row fails with a message
  asking you to record those lines manually.
- Valid rows are passed to the same `recordCount` service used for manual
  entry, so variance analysis, blind-count rules, and audit logging are
  identical.
- If no valid quantities are found, the import reports that the file contained
  no counted quantities.
- The count must be in `counting`, `recount`, or `variance_review` state. A
  completed or cancelled count rejects the import through the normal count
  rules.

### 4.3 Download and upload flow

1. Open the count.
2. Select **Download template**. The generated sheet contains every count line
   with `item_code`, `batch_number`, the current counted quantity if any, and
   `notes`.
3. Fill in the physical counts. Leave rows you did not count blank.
4. Save as `.xlsx` or `.csv`.
5. Select **Upload counts**, choose the file, and confirm.
6. Review the summary and any row errors.

Blind counts never expose the expected quantity in the template or the screen,
so the sheet cannot leak the system balance to the counter.

## 5. Interpreting the summary

Example:

```text
12 items created; 34 items updated; 2 duplicate codes skipped; 3 rows failed.
```

| Part | Meaning |
|------|---------|
| created | New records added in this import. |
| updated | Existing records changed in this import. |
| duplicate codes skipped | Rows whose code already appeared earlier in the file. |
| rows failed | Rows rejected with an individual error message. |

The duplicate phrase is omitted when zero. The failure phrase is omitted when
zero. A failed row does not roll back the rows that succeeded.

## 6. Error messages

| Message | Cause | Fix |
|---------|-------|-----|
| `The code column is required.` | Blank code cell in the category import. | Fill the code. |
| `The name column is required.` | Blank name on a new or updated record where no current name exists, or blank in the row. | Fill the name. |
| `The category code 'X' does not exist.` | Unknown or deleted category. | Create the category first, or correct the code. |
| `The base unit code 'X' does not exist.` | Unknown or deleted unit. | Create the unit first, or correct the code. |
| `The tracking type value 'X' is not valid.` | Enum typo. | Use `none`, `batch`, `serial`, or `batch_serial`. |
| `The valuation method value 'X' is not valid.` | Enum typo. | Use `weighted_average` or `fifo`. |
| `Boolean columns must contain 1/0, yes/no or true/false.` | Unsupported boolean text. | Use a supported value or leave blank. |
| `The minimum stock value must be numeric.` | Text in a decimal column. | Enter a plain number. |
| `The shelf life days value must be a whole number.` | Decimal in an integer column. | Enter a whole number. |
| `Standard cost cannot be negative.` | Negative cost. | Use zero or a positive value. |
| `Maximum stock must be greater than or equal to minimum stock.` | Inverted bounds. | Correct one of the two values. |
| `Tracking type cannot change once batches or serial numbers exist.` | Attempt to change tracking on an item with stock history. | Keep the tracking type; create a new item if truly needed. |
| `A category cannot be its own parent.` | `parent_code` equals `code`. | Remove the parent. |
| `A category cannot be nested under one of its descendants.` | Circular move. | Choose a different parent. |
| `Category nesting is limited to five levels.` | Too deep. | Flatten the hierarchy. |
| `Row N: parent category 'X' was not found or forms a cycle.` | Parent missing or circular within the file. | Create the parent, or add it earlier in the same file. |
| `The counted quantity must be numeric.` | Text in the count sheet. | Enter a number or leave blank. |
| `The counted quantity cannot be negative.` | Negative count. | Enter zero or a positive count. |
| `No count line matches item 'X' and batch 'Y'.` | Item or batch is not in this count scope. | Check the count scope and the code. |
| `Item 'X' and batch 'Y' match multiple count lines; record those lines manually.` | Ambiguous match. | Add the batch number or count manually. |

## 7. Recommended import order

1. **Units of measure** (manual entry; no spreadsheet import).
2. **Categories**, parents before children where practical, though order within
   the file is flexible.
3. **Items**, referencing the category and unit codes just created.
4. **Suppliers** (manual entry; no spreadsheet import).
5. **Stock count quantities**, after the count has been started and the
   template downloaded.

There is no spreadsheet import for warehouses, suppliers, users, or
organization data. Those are entered through their screens or seeded.

## 8. Preparing clean data

- Export from your source system with a plain code column; avoid leading
  apostrophes or hidden characters.
- Keep codes short, uppercase, and stable.
- Do not put multiple values in one cell.
- Remove totals, blank rows inside the data, and repeated heading rows.
- Do not use merged cells.
- Save CSV as UTF-8 to preserve special characters.
- Test with 5–10 rows before importing a large file.
- Keep the original file and the import summary for audit purposes.

## 9. Related documents

- [16 - User Guide](16-user-guide.md)
- [17 - Administration Guide](17-administration-guide.md)
- [03 - Database Schema](03-database-schema.md)
- [07 - Enums](07-enums.md)
- [14 - System Test Cases and Flow](14-system-test-cases-and-flow.md)

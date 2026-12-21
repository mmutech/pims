export interface User {
  id: number;
  name: string;
  email: string;
}

export interface CountSummary {
  id: number;
  document_number: string;
  warehouse: string;
  count_type: string;
  scope_description: string | null;
  status: string;
  item_count: number;
  counted_item_count: number;
  started_at: string | null;
  can_start: boolean;
  can_count: boolean;
}

export interface CountItem {
  id: number;
  item_name: string;
  item_code: string;
  unit: string | null;
  batch_number: string | null;
  serial_number: string | null;
  location: string;
  expected_quantity: string | null;
  counted_quantity: string | null;
  notes: string | null;
}

export interface StockCount extends CountSummary {
  items: CountItem[];
  items_meta: Paginated<CountItem>['meta'];
  can_count: boolean;
}

export interface CountEntry {
  stock_count_item_id: number;
  counted_quantity: string;
  notes?: string;
}

export interface Paginated<T> {
  data: T[];
  meta: {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
}

export type ApprovalActionType = 'approve' | 'reject' | 'return';

export interface ApprovalStageSummary {
  sequence: number;
  name: string;
  approval_mode: string;
  status: string;
  required_approvals: number;
  received_approvals: number;
  sla_due_at: string | null;
  is_overdue: boolean;
  blocked_reason: string | null;
  assignees: { name: string; status: string }[];
}

export interface ApprovalSummary {
  id: number;
  document_type: string;
  document_number: string;
  status: string;
  requester: { id: number; name: string } | null;
  requested_at: string | null;
  expires_at: string | null;
  amount: string | null;
  currency: string | null;
  stage: ApprovalStageSummary | null;
  can_act: boolean;
  available_actions: ApprovalActionType[];
}

export interface ApprovalDetail extends ApprovalSummary {
  flow: { name: string; version: number } | null;
  stages: ApprovalStageSummary[];
  actions: {
    action: string;
    actor: string;
    stage: string | null;
    comment: string | null;
    acted_at: string | null;
  }[];
}

export interface DocumentList<T> extends Paginated<T> {
  can_create: boolean;
}

export interface NamedOption {
  id: number;
  name: string;
}

export interface WarehouseRef {
  id: number;
  code: string;
  name: string;
}

export interface UserRef {
  id: number;
  name: string;
  email: string;
}

export interface ValueLabel {
  value: string;
  label: string;
}

export interface DistributionOptions {
  warehouses: WarehouseRef[];
  departments: NamedOption[];
  default_department_id?: number | null;
  default_department?: NamedOption | null;
  cost_centers: NamedOption[];
  projects: NamedOption[];
  priorities: ValueLabel[];
}

export interface CatalogItem {
  id: number;
  code: string;
  name: string;
  unit_of_measure_id: number;
  unit: string | null;
  tracking_type: string | null;
}

export interface NamedDocument {
  id: number;
  document_number: string;
}

/* Material requisitions */

export interface RequisitionSummary {
  id: number;
  document_number: string;
  status: string;
  requesting_department: NamedOption | null;
  destination_warehouse: WarehouseRef | null;
  destinations: {
    warehouse: WarehouseRef | null;
    allocated_quantity: string;
  }[];
  requester: UserRef | null;
  project: NamedOption | null;
  purpose: string;
  required_by: string | null;
  priority: string;
  item_count: number;
  created_at: string | null;
  can_update: boolean;
  can_submit: boolean;
  can_view_destination_warehouse: boolean;
  can_assign_warehouse: boolean;
  can_reserve: boolean;
  can_cancel: boolean;
}

export interface AvailableDestinationItem {
  material_requisition_item_id: number;
  item_id: number;
  item_code: string;
  item_name: string;
  unit: string;
  required_quantity: string;
  available_quantity: string;
  is_sufficient: boolean;
}

export interface AvailableDestination {
  warehouse_id: number;
  code: string;
  name: string;
  fulfillment_status: 'full' | 'partial' | 'none';
  already_assigned: boolean;
  matched_items_count: number;
  fulfilled_items_count: number;
  total_items_count: number;
  items: AvailableDestinationItem[];
}

export interface RequisitionItem {
  id: number;
  item_id: number;
  item_name: string | null;
  item_code: string | null;
  unit: string | null;
  requested_quantity: string;
  approved_quantity: string;
  reserved_quantity: string;
  issued_quantity: string;
  outstanding_quantity: string;
  notes: string | null;
}

export interface RequisitionDetail extends RequisitionSummary {
  cost_center: NamedOption | null;
  approved_by: UserRef | null;
  approved_at: string | null;
  cancelled_at: string | null;
  cancellation_reason: string | null;
  has_open_reservation: boolean;
  can_create_issue: boolean;
  available_destinations: AvailableDestination[];
  items: RequisitionItem[];
  issues: {
    id: number;
    document_number: string;
    status: string;
    issue_date: string | null;
    warehouse: WarehouseRef | null;
  }[];
}

/* Stock issues */

export interface IssueSummary {
  id: number;
  document_number: string;
  status: string;
  requisition: NamedDocument | null;
  warehouse: WarehouseRef | null;
  issued_to: UserRef | null;
  issued_by: UserRef | null;
  issue_date: string | null;
  item_count: number;
  posted_at: string | null;
  acknowledged: boolean;
  created_at: string | null;
  can_post: boolean;
  can_reverse: boolean;
  can_cancel: boolean;
  can_acknowledge: boolean;
}

export interface IssueItem {
  id: number;
  item_id: number;
  item_name: string | null;
  item_code: string | null;
  unit: string | null;
  quantity: string;
  batch_number: string | null;
  location: string | null;
}

export interface IssueDetail extends IssueSummary {
  posted_by: UserRef | null;
  cancelled_at: string | null;
  cancellation_reason: string | null;
  reversal_reason: string | null;
  acknowledgement: {
    acknowledged_at: string | null;
    comment: string | null;
    acknowledged_by: UserRef | null;
  } | null;
  items: IssueItem[];
}

export interface IssueOptionLine {
  material_requisition_item_id: number;
  stock_reservation_item_id: number;
  item_id: number;
  item_name: string | null;
  item_code: string | null;
  unit: string | null;
  batch_number: string | null;
  location: string | null;
  outstanding_quantity: string;
}

export interface IssueCreateOption {
  id: number;
  document_number: string;
  status: string;
  requesting_department: NamedOption | null;
  destination_warehouse: WarehouseRef | null;
  destinations: {
    warehouse: WarehouseRef | null;
    allocated_quantity: string;
  }[];
  requester: UserRef | null;
  project: NamedOption | null;
  reservation_id: number;
  lines: IssueOptionLine[];
}

export interface IssueReturnLine {
  item_id: number;
  unit_of_measure_id: number;
  item_name: string | null;
  item_code: string | null;
  unit: string | null;
  max_returnable: string;
  condition: string;
  requires_batch: boolean;
  requires_serial: boolean;
  batch_id: string;
  serial_number_id: number | null;
  batches: { id: number; label: string }[];
}

/* Stock transfers */

export interface TransferSummary {
  id: number;
  document_number: string;
  status: string;
  source_warehouse: WarehouseRef | null;
  destination_warehouse: WarehouseRef | null;
  requester: UserRef | null;
  reason: string;
  required_by: string | null;
  item_count: number;
  created_at: string | null;
  can_update: boolean;
  can_submit: boolean;
  can_dispatch: boolean;
  can_receive: boolean;
  can_resolve_discrepancy: boolean;
  can_cancel: boolean;
}

export interface TransferItem {
  id: number;
  item_id: number;
  item_name: string | null;
  item_code: string | null;
  unit: string | null;
  tracking_type: string | null;
  requires_batch: boolean;
  requested_quantity: string;
  approved_quantity: string;
  dispatched_quantity: string;
  received_quantity: string;
  variance_quantity: string;
  remaining_to_dispatch: string;
}

export interface TransferDispatchLine {
  id: number;
  item_name: string | null;
  item_code: string | null;
  unit: string | null;
  quantity: string;
  received_quantity: string;
  remaining: string;
}

export interface TransferDispatch {
  id: number;
  document_number: string;
  status: string;
  dispatched_at: string | null;
  vehicle_number: string | null;
  driver_name: string | null;
  dispatched_by: UserRef | null;
  items: TransferDispatchLine[];
}

export interface TransferReceipt {
  id: number;
  document_number: string;
  received_at: string | null;
  received_by: UserRef | null;
  notes: string | null;
}

export interface TransferDiscrepancy {
  id: number;
  variance_type: string;
  quantity: string;
  resolution: string;
  notes: string | null;
  item_name: string | null;
  resolved_by: UserRef | null;
  resolved_at: string | null;
}

export interface TransferDispatchOption {
  stock_transfer_item_id: number;
  item_name: string | null;
  item_code: string | null;
  unit: string | null;
  remaining: string;
  requires_batch: boolean;
  batches: { id: number; label: string }[];
}

export interface TransferReceiveOption {
  id: number;
  document_number: string;
  dispatched_at: string | null;
  vehicle_number: string | null;
  driver_name: string | null;
  lines: {
    dispatch_item_id: number;
    item_name: string | null;
    item_code: string | null;
    unit: string | null;
    remaining: string;
  }[];
}

export interface TransferDetail extends TransferSummary {
  approved_by: UserRef | null;
  approved_at: string | null;
  completed_at: string | null;
  cancelled_at: string | null;
  cancellation_reason: string | null;
  items: TransferItem[];
  dispatch_lines: TransferDispatchOption[];
  dispatches: TransferDispatch[];
  receipts: TransferReceipt[];
  discrepancies: TransferDiscrepancy[];
  receive_dispatches: TransferReceiveOption[];
}

/* Material returns */

export interface ReturnSummary {
  id: number;
  document_number: string;
  status: string;
  return_type: string;
  original_issue: {
    id: number;
    document_number: string;
    requisition_document_number: string | null;
  } | null;
  warehouse: WarehouseRef | null;
  returned_by: UserRef | null;
  reason: string;
  item_count: number;
  posted_at: string | null;
  created_at: string | null;
  can_update: boolean;
  can_assess: boolean;
  can_post: boolean;
  can_cancel: boolean;
}

export interface ReturnAssessment {
  condition: string;
  accepted_quantity: string;
  rejected_quantity: string;
  disposition: string;
  findings: string | null;
  assessed_at: string | null;
  assessor: UserRef | null;
}

export interface ReturnItem {
  id: number;
  item_id: number;
  item_name: string | null;
  item_code: string | null;
  unit: string | null;
  tracking_type: string | null;
  requires_batch: boolean;
  requires_serial: boolean;
  returned_quantity: string;
  accepted_quantity: string;
  rejected_quantity: string;
  condition: string;
  batch_number: string | null;
  notes: string | null;
  assessment: ReturnAssessment | null;
}

export interface ReturnAssessmentLine {
  material_return_item_id: number;
  item_name: string | null;
  item_code: string | null;
  returned_quantity: string;
  condition: string;
  default_disposition: string;
}

export interface ReturnDetail extends ReturnSummary {
  received_by: UserRef | null;
  items: ReturnItem[];
  assessment_lines: ReturnAssessmentLine[];
}

export interface ReturnOptions extends DistributionOptions {
  return_types: ValueLabel[];
  conditions: ValueLabel[];
  dispositions: ValueLabel[];
  issues: {
    id: number;
    document_number: string;
    requisition: NamedDocument | null;
    warehouse: WarehouseRef | null;
    issued_to: UserRef | null;
    issue_date: string | null;
  }[];
}

/* Receiving - SRA */

export interface ReceiptAdviceSummary {
  id: number;
  document_number: string;
  status: string;
  purchase_order: NamedDocument | null;
  warehouse: WarehouseRef | null;
  supplier: NamedOption | null;
  expected_delivery_date: string | null;
  delivery_note_number: string | null;
  item_count: number;
  created_at: string | null;
  can_update: boolean;
  can_submit: boolean;
  can_cancel: boolean;
  can_verify: boolean;
  can_start_inspection: boolean;
  can_create_grn: boolean;
}

export interface SraItem {
  id: number;
  item_id: number;
  item_code: string | null;
  item_name: string | null;
  unit: string | null;
  expected_quantity: string;
  delivered_quantity: string;
  batch_number: string | null;
  serial_numbers: string[] | null;
  condition_notes: string | null;
}

export interface SraVerificationItem {
  id: number;
  sra_item_id: number;
  item_code: string | null;
  item_name: string | null;
  verified_quantity: string;
  damaged_quantity: string;
  short_quantity: string;
  condition: string | null;
  notes: string | null;
}

export interface SraVerification {
  id: number;
  status: string;
  discrepancy_summary: string | null;
  verified_by: UserRef | null;
  verified_at: string | null;
  items: SraVerificationItem[];
}

export interface SraInspectionFinding {
  finding_type: string;
  severity: string;
  description: string | null;
}

export interface SraInspectionItem {
  id: number;
  sra_item_id: number;
  item_code: string | null;
  item_name: string | null;
  inspected_quantity: string;
  accepted_quantity: string;
  rejected_quantity: string;
  quarantined_quantity: string;
  result: string | null;
  notes: string | null;
  findings: SraInspectionFinding[];
}

export interface SraInspection {
  id: number;
  status: string;
  method: string | null;
  sample_size: string | null;
  summary: string | null;
  inspection_date: string | null;
  inspector: UserRef | null;
  items: SraInspectionItem[];
}

export interface ReceiptAdviceDetail extends ReceiptAdviceSummary {
  received_by: UserRef | null;
  verified_at: string | null;
  cancelled_at: string | null;
  cancellation_reason: string | null;
  items: SraItem[];
  verification: SraVerification | null;
  inspections: SraInspection[];
  grns: NamedDocument[];
  inspection_options: {
    methods: ValueLabel[];
    results: ValueLabel[];
    finding_types: ValueLabel[];
    severities: ValueLabel[];
  };
}

export interface ReceiptAdvicePoLine {
  id: number;
  item_id: number;
  item_code: string | null;
  item_name: string | null;
  unit: string | null;
  ordered_quantity: string;
  received_quantity: string;
  remaining_quantity: string;
  unit_price: string | null;
}

export interface ReceiptAdvicePoOption {
  id: number;
  document_number: string;
  supplier_id: number | null;
  delivery_warehouse_id: number | null;
  status: string;
  lines: ReceiptAdvicePoLine[];
}

export interface ReceiptAdviceOptions {
  warehouses: WarehouseRef[];
  suppliers: NamedOption[];
  purchase_orders: ReceiptAdvicePoOption[];
}

export interface SraInput {
  purchase_order_id: number;
  expected_delivery_date?: string;
  vehicle_number?: string;
  driver_name?: string;
  driver_phone?: string;
  delivery_note_number?: string;
  items: {
    purchase_order_item_id: number;
    expected_quantity: string;
    delivered_quantity: string;
    batch_number?: string;
    serial_numbers?: string[];
    condition_notes?: string;
  }[];
}

export interface VerifyInputItem {
  sra_item_id: number;
  verified_quantity: string;
  damaged_quantity: string;
  condition?: string;
  notes?: string;
}

export interface VerifyInput {
  discrepancy_summary?: string;
  items: VerifyInputItem[];
}

export interface InspectionStartInput {
  method?: string;
  sample_size?: string;
}

export interface InspectionRecordInputItem {
  sra_item_id: number;
  inspected_quantity: string;
  accepted_quantity: string;
  rejected_quantity: string;
  quarantined_quantity: string;
  result?: string;
  notes?: string;
  findings?: {
    finding_type: string;
    severity: string;
    description: string;
  }[];
}

export interface InspectionRecordInput {
  method?: string;
  sample_size?: string;
  summary?: string;
  inspection_date?: string;
  items: InspectionRecordInputItem[];
}

/* Receiving - GRN */

export interface GoodsReceivedNoteSummary {
  id: number;
  document_number: string;
  status: string;
  sra: NamedDocument | null;
  purchase_order: NamedDocument | null;
  warehouse: WarehouseRef | null;
  supplier: NamedOption | null;
  item_count: number;
  posted_at: string | null;
  created_at: string | null;
  can_post: boolean;
  can_cancel: boolean;
  can_reverse: boolean;
}

export interface GoodsReceivedNoteItem {
  id: number;
  item_id: number;
  item_code: string | null;
  item_name: string | null;
  unit: string | null;
  ordered_quantity: string;
  received_quantity: string;
  accepted_quantity: string;
  rejected_quantity: string;
  unit_cost: string;
  notes: string | null;
}

export interface GoodsReceivedNoteDetail extends GoodsReceivedNoteSummary {
  posted_by: UserRef | null;
  created_by: UserRef | null;
  reversal_of: NamedDocument | null;
  received_date: string | null;
  items: GoodsReceivedNoteItem[];
}

export interface GrnSraOption {
  id: number;
  document_number: string;
  purchase_order: NamedDocument | null;
  warehouse: WarehouseRef | null;
  supplier: NamedOption | null;
  status: string;
  requires_quality_inspection: boolean;
  has_completed_inspection: boolean;
  items: { sra_item_id: number; item_code: string | null; item_name: string | null; unit: string | null; delivered_quantity: string }[];
}

export interface GrnOptions {
  sras: GrnSraOption[];
}

/* Receiving - Supplier returns */

export interface SupplierReturnSummary {
  id: number;
  document_number: string;
  status: string;
  supplier: NamedOption | null;
  warehouse: WarehouseRef | null;
  grn: NamedDocument | null;
  reason: string | null;
  item_count: number;
  posted_at: string | null;
  created_at: string | null;
  can_post: boolean;
  can_cancel: boolean;
}

export interface SupplierReturnItem {
  id: number;
  item_id: number;
  item_code: string | null;
  item_name: string | null;
  unit: string | null;
  quantity: string;
  unit_cost: string | null;
  batch_number: string | null;
  serial_numbers: string[] | null;
  notes: string | null;
}

export interface SupplierReturnDetail extends SupplierReturnSummary {
  return_date: string | null;
  credit_note_number: string | null;
  created_by: UserRef | null;
  posted_by: UserRef | null;
  items: SupplierReturnItem[];
}

export interface SupplierReturnGrnOption {
  id: number;
  document_number: string;
  supplier: NamedOption | null;
  warehouse: WarehouseRef | null;
  items: {
    id: number;
    item_id: number;
    unit_of_measure_id: number;
    item_code: string | null;
    item_name: string | null;
    unit: string | null;
    accepted_quantity: string;
    unit_cost: string | null;
  }[];
}

export interface SupplierReturnOptions {
  warehouses: WarehouseRef[];
  suppliers: NamedOption[];
  grns: SupplierReturnGrnOption[];
}

export interface SupplierReturnInput {
  supplier_id: number;
  warehouse_id: number;
  grn_id?: number;
  return_date?: string;
  credit_note_number?: string;
  reason: string;
  items: {
    grn_item_id?: number;
    item_id: number;
    unit_of_measure_id: number;
    quantity: string;
    unit_cost: string;
    batch_number?: string;
    serial_numbers?: string[];
    notes?: string;
  }[];
}


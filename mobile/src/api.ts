import { Platform } from 'react-native';
import type {
  ApprovalActionType,
  ApprovalDetail,
  ApprovalSummary,
  CatalogItem,
  CountEntry,
  CountSummary,
  DistributionOptions,
  DocumentList,
  GoodsReceivedNoteDetail,
  GoodsReceivedNoteSummary,
  GrnOptions,
  InspectionRecordInput,
  InspectionStartInput,
  IssueCreateOption,
  IssueDetail,
  IssueReturnLine,
  IssueSummary,
  Paginated,
  ReceiptAdviceDetail,
  ReceiptAdviceOptions,
  ReceiptAdviceSummary,
  RequisitionDetail,
  RequisitionSummary,
  ReturnDetail,
  ReturnOptions,
  ReturnSummary,
  SraInput,
  StockCount,
  SupplierReturnDetail,
  SupplierReturnInput,
  SupplierReturnOptions,
  SupplierReturnSummary,
  TransferDetail,
  TransferSummary,
  User,
  VerifyInput,
} from './types';

const configuredBaseUrl = process.env.EXPO_PUBLIC_API_URL?.trim();
const baseUrl =
  configuredBaseUrl ||
  `http://${Platform.OS === 'android' ? '192.168.2.70' : 'localhost'}:8000/api/v1`;

interface LoginResponse {
  token: string;
  user: User;
}

export class ApiError extends Error {
  constructor(
    message: string,
    readonly status: number,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

async function request<T>(
  path: string,
  options: RequestInit = {},
  token?: string,
): Promise<T> {
  let response: Response;

  try {
    response = await fetch(`${baseUrl.replace(/\/$/, '')}${path}`, {
      ...options,
      headers: {
        Accept: 'application/json',
        ...(options.body ? { 'Content-Type': 'application/json' } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...options.headers,
      },
    });
  } catch {
    throw new Error(
      `Could not connect to ${baseUrl}. Check the server address and network connection.`,
    );
  }

  const body: unknown = await response.json().catch(() => null);
  if (!response.ok) {
    throw new ApiError(getErrorMessage(body), response.status);
  }

  return body as T;
}

function getErrorMessage(body: unknown): string {
  if (typeof body !== 'object' || body === null) {
    return 'The server returned an unexpected response.';
  }

  const response = body as {
    message?: unknown;
    errors?: Record<string, unknown>;
  };
  const firstError = Object.values(response.errors ?? {}).flat()[0];

  if (typeof firstError === 'string') return firstError;
  if (typeof response.message === 'string') return response.message;

  return 'The request could not be completed.';
}

export interface AuthLocationPayload {
  latitude?: number;
  longitude?: number;
  accuracy?: number | null;
  client_time?: string;
  device_platform?: string;
}

export function login(
  email: string,
  password: string,
  payload: AuthLocationPayload = {},
): Promise<LoginResponse> {
  return request<LoginResponse>('/login', {
    method: 'POST',
    body: JSON.stringify({ email, password, ...payload }),
  });
}

export function getCurrentUser(token: string): Promise<User> {
  return request<User>('/me', {}, token);
}

export function changePassword(
  token: string,
  currentPassword: string,
  password: string,
): Promise<{ message: string }> {
  return request<{ message: string }>(
    '/change-password',
    {
      method: 'POST',
      body: JSON.stringify({
        current_password: currentPassword,
        password,
        password_confirmation: password,
      }),
    },
    token,
  );
}

export function logout(
  token: string,
  payload: AuthLocationPayload = {},
): Promise<{ message: string }> {
  return request<{ message: string }>(
    '/logout',
    { method: 'DELETE', body: JSON.stringify(payload) },
    token,
  );
}

export function registerPushToken(
  token: string,
  expoPushToken: string,
  devicePlatform: string,
): Promise<{ message: string }> {
  return request<{ message: string }>(
    '/push-tokens',
    {
      method: 'POST',
      body: JSON.stringify({
        expo_push_token: expoPushToken,
        device_platform: devicePlatform,
      }),
    },
    token,
  );
}

export function unregisterPushToken(
  token: string,
  expoPushToken: string,
): Promise<{ message: string }> {
  return request<{ message: string }>(
    '/push-tokens',
    {
      method: 'DELETE',
      body: JSON.stringify({ expo_push_token: expoPushToken }),
    },
    token,
  );
}

export function getApprovals(
  token: string,
  page = 1,
  search = '',
): Promise<Paginated<ApprovalSummary>> {
  const query = new URLSearchParams({ page: String(page) });
  if (search.trim() !== '') query.set('search', search.trim());

  return request<Paginated<ApprovalSummary>>(
    `/approvals?${query.toString()}`,
    {},
    token,
  );
}

export function getApproval(
  token: string,
  id: number,
): Promise<ApprovalDetail> {
  return request<ApprovalDetail>(`/approvals/${id}`, {}, token);
}

export function actOnApproval(
  token: string,
  id: number,
  action: ApprovalActionType,
  comment?: string,
): Promise<ApprovalDetail> {
  return request<ApprovalDetail>(
    `/approvals/${id}/act`,
    {
      method: 'POST',
      body: JSON.stringify({ action, comment }),
    },
    token,
  );
}

export function getCounts(
  token: string,
  page = 1,
  search = '',
): Promise<Paginated<CountSummary>> {
  const query = new URLSearchParams({ page: String(page) });
  if (search.trim() !== '') query.set('search', search.trim());

  return request<Paginated<CountSummary>>(
    `/stock-counts?${query.toString()}`,
    {},
    token,
  );
}

export function getCount(
  token: string,
  id: number,
  page = 1,
  search = '',
): Promise<StockCount> {
  const query = new URLSearchParams({ items_page: String(page) });
  if (search.trim() !== '') query.set('items_search', search.trim());

  return request<StockCount>(
    `/stock-counts/${id}?${query.toString()}`,
    {},
    token,
  );
}

export function startCount(token: string, id: number): Promise<StockCount> {
  return request<StockCount>(`/stock-counts/${id}/start`, { method: 'POST' }, token);
}

export function recordEntries(
  token: string,
  id: number,
  entries: CountEntry[],
  search = '',
): Promise<StockCount> {
  const query = new URLSearchParams();
  if (search.trim() !== '') query.set('items_search', search.trim());
  const queryString = query.toString();

  return request<StockCount>(
    `/stock-counts/${id}/entries${queryString ? `?${queryString}` : ''}`,
    {
      method: 'POST',
      body: JSON.stringify({ entries }),
    },
    token,
  );
}

/* Shared helpers */

function listQuery(page: number, search: string, status: string | null): string {
  const query = new URLSearchParams({ page: String(page) });
  if (search.trim() !== '') query.set('search', search.trim());
  if (status) query.set('status', status);
  return query.toString();
}

export function searchCatalogItems(
  token: string,
  search: string,
): Promise<{ data: CatalogItem[] }> {
  const query = new URLSearchParams({ search: search.trim(), limit: '25' });
  return request<{ data: CatalogItem[] }>(
    `/catalog/items?${query.toString()}`,
    {},
    token,
  );
}

/* Material requisitions */

export interface RequisitionInput {
  requesting_department_id?: number;
  purpose: string;
  priority: string;
  required_by?: string;
  cost_center_id?: number;
  project_id?: number;
  items: {
    item_id: number;
    unit_of_measure_id: number;
    requested_quantity: string;
    notes?: string;
  }[];
}

export function getRequisitionOptions(token: string): Promise<DistributionOptions> {
  return request<DistributionOptions>('/material-requisitions/options', {}, token);
}

export function getRequisitions(
  token: string,
  page = 1,
  search = '',
  status: string | null = null,
): Promise<DocumentList<RequisitionSummary>> {
  return request<DocumentList<RequisitionSummary>>(
    `/material-requisitions?${listQuery(page, search, status)}`,
    {},
    token,
  );
}

export function getRequisition(token: string, id: number): Promise<RequisitionDetail> {
  return request<RequisitionDetail>(`/material-requisitions/${id}`, {}, token);
}

export function createRequisition(
  token: string,
  input: RequisitionInput,
): Promise<RequisitionDetail> {
  return request<RequisitionDetail>(
    '/material-requisitions',
    { method: 'POST', body: JSON.stringify(input) },
    token,
  );
}

export function submitRequisition(token: string, id: number): Promise<RequisitionDetail> {
  return request<RequisitionDetail>(
    `/material-requisitions/${id}/submit`,
    { method: 'POST' },
    token,
  );
}

export interface DestinationAllocationInput {
  warehouse_id: number;
  items: {
    material_requisition_item_id: number;
    quantity: string;
  }[];
}

export function assignRequisitionWarehouse(
  token: string,
  id: number,
  destinations: DestinationAllocationInput[],
): Promise<RequisitionDetail> {
  return request<RequisitionDetail>(
    `/material-requisitions/${id}/assign-warehouse`,
    {
      method: 'POST',
      body: JSON.stringify({ destinations }),
    },
    token,
  );
}

export function reserveRequisition(token: string, id: number): Promise<RequisitionDetail> {
  return request<RequisitionDetail>(
    `/material-requisitions/${id}/reserve`,
    { method: 'POST' },
    token,
  );
}

export function cancelRequisition(
  token: string,
  id: number,
  reason: string,
): Promise<RequisitionDetail> {
  return request<RequisitionDetail>(
    `/material-requisitions/${id}/cancel`,
    { method: 'POST', body: JSON.stringify({ reason }) },
    token,
  );
}

/* Stock issues */

export interface IssueInput {
  material_requisition_id: number;
  issue_date?: string;
  items: {
    material_requisition_item_id: number;
    stock_reservation_item_id: number;
    quantity: string;
  }[];
}

export function getIssues(
  token: string,
  page = 1,
  search = '',
  status: string | null = null,
): Promise<DocumentList<IssueSummary>> {
  return request<DocumentList<IssueSummary>>(
    `/stock-issues?${listQuery(page, search, status)}`,
    {},
    token,
  );
}

export function getIssueCreateOptions(
  token: string,
): Promise<{ data: IssueCreateOption[] }> {
  return request<{ data: IssueCreateOption[] }>('/stock-issues/create-options', {}, token);
}

export function getIssue(token: string, id: number): Promise<IssueDetail> {
  return request<IssueDetail>(`/stock-issues/${id}`, {}, token);
}

export function createIssue(token: string, input: IssueInput): Promise<IssueDetail> {
  return request<IssueDetail>(
    '/stock-issues',
    { method: 'POST', body: JSON.stringify(input) },
    token,
  );
}

export function postIssue(token: string, id: number): Promise<IssueDetail> {
  return request<IssueDetail>(`/stock-issues/${id}/post`, { method: 'POST' }, token);
}

export function reverseIssue(
  token: string,
  id: number,
  reason: string,
): Promise<IssueDetail> {
  return request<IssueDetail>(
    `/stock-issues/${id}/reverse`,
    { method: 'POST', body: JSON.stringify({ reason }) },
    token,
  );
}

export function cancelIssue(
  token: string,
  id: number,
  reason: string,
): Promise<IssueDetail> {
  return request<IssueDetail>(
    `/stock-issues/${id}/cancel`,
    { method: 'POST', body: JSON.stringify({ reason }) },
    token,
  );
}

export function acknowledgeIssue(
  token: string,
  id: number,
  comment: string,
): Promise<IssueDetail> {
  return request<IssueDetail>(
    `/stock-issues/${id}/acknowledge`,
    { method: 'POST', body: JSON.stringify({ comment }) },
    token,
  );
}

export function getIssueReturnLines(
  token: string,
  id: number,
): Promise<{
  issue: {
    id: number;
    document_number: string;
    warehouse: { id: number; code: string; name: string } | null;
    requisition: { id: number; document_number: string } | null;
  };
  data: IssueReturnLine[];
}> {
  return request(`/stock-issues/${id}/return-lines`, {}, token);
}

/* Stock transfers */

export interface TransferInput {
  source_warehouse_id: number;
  destination_warehouse_id: number;
  reason: string;
  required_by?: string;
  items: {
    item_id: number;
    unit_of_measure_id: number;
    requested_quantity: string;
  }[];
}

export interface TransferDispatchInput {
  vehicle_number?: string;
  driver_name?: string;
  dispatched_at?: string;
  lines: {
    stock_transfer_item_id: number;
    quantity: string;
    batch_id?: number;
  }[];
}

export interface TransferReceiptInput {
  dispatch_id: number;
  received_at?: string;
  notes?: string;
  lines: {
    dispatch_item_id: number;
    received_quantity?: string;
    damaged_quantity?: string;
    missing_quantity?: string;
  }[];
}

export function getTransferOptions(token: string): Promise<DistributionOptions> {
  return request<DistributionOptions>('/stock-transfers/options', {}, token);
}

export function getTransfers(
  token: string,
  page = 1,
  search = '',
  status: string | null = null,
): Promise<DocumentList<TransferSummary>> {
  return request<DocumentList<TransferSummary>>(
    `/stock-transfers?${listQuery(page, search, status)}`,
    {},
    token,
  );
}

export function getTransfer(token: string, id: number): Promise<TransferDetail> {
  return request<TransferDetail>(`/stock-transfers/${id}`, {}, token);
}

export function createTransfer(
  token: string,
  input: TransferInput,
): Promise<TransferDetail> {
  return request<TransferDetail>(
    '/stock-transfers',
    { method: 'POST', body: JSON.stringify(input) },
    token,
  );
}

export function submitTransfer(token: string, id: number): Promise<TransferDetail> {
  return request<TransferDetail>(
    `/stock-transfers/${id}/submit`,
    { method: 'POST' },
    token,
  );
}

export function cancelTransfer(
  token: string,
  id: number,
  reason: string,
): Promise<TransferDetail> {
  return request<TransferDetail>(
    `/stock-transfers/${id}/cancel`,
    { method: 'POST', body: JSON.stringify({ reason }) },
    token,
  );
}

export function dispatchTransfer(
  token: string,
  id: number,
  input: TransferDispatchInput,
): Promise<TransferDetail> {
  return request<TransferDetail>(
    `/stock-transfers/${id}/dispatch`,
    { method: 'POST', body: JSON.stringify(input) },
    token,
  );
}

export function receiveTransfer(
  token: string,
  id: number,
  input: TransferReceiptInput,
): Promise<TransferDetail> {
  return request<TransferDetail>(
    `/stock-transfers/${id}/receive`,
    { method: 'POST', body: JSON.stringify(input) },
    token,
  );
}

export function resolveTransferDiscrepancy(
  token: string,
  transferId: number,
  discrepancyId: number,
  resolution: string,
  notes: string,
): Promise<TransferDetail> {
  return request<TransferDetail>(
    `/stock-transfers/${transferId}/discrepancies/${discrepancyId}/resolve`,
    { method: 'POST', body: JSON.stringify({ resolution, notes }) },
    token,
  );
}

/* Material returns */

export interface ReturnInput {
  return_type: string;
  warehouse_id: number;
  original_issue_id: number;
  reason: string;
  items: {
    item_id: number;
    unit_of_measure_id: number;
    returned_quantity: string;
    condition: string;
    batch_id?: number;
    serial_number_id?: number;
    notes?: string;
  }[];
}

export interface ReturnAssessmentInput {
  material_return_item_id: number;
  condition: string;
  disposition: string;
  accepted_quantity: string;
  rejected_quantity: string;
  findings?: string;
}

export function getReturnOptions(token: string): Promise<ReturnOptions> {
  return request<ReturnOptions>('/material-returns/options', {}, token);
}

export function getReturns(
  token: string,
  page = 1,
  search = '',
  status: string | null = null,
): Promise<DocumentList<ReturnSummary>> {
  return request<DocumentList<ReturnSummary>>(
    `/material-returns?${listQuery(page, search, status)}`,
    {},
    token,
  );
}

export function getReturn(token: string, id: number): Promise<ReturnDetail> {
  return request<ReturnDetail>(`/material-returns/${id}`, {}, token);
}

export function createReturn(token: string, input: ReturnInput): Promise<ReturnDetail> {
  return request<ReturnDetail>(
    '/material-returns',
    { method: 'POST', body: JSON.stringify(input) },
    token,
  );
}

export function assessReturn(
  token: string,
  id: number,
  items: ReturnAssessmentInput[],
): Promise<ReturnDetail> {
  return request<ReturnDetail>(
    `/material-returns/${id}/assess`,
    { method: 'POST', body: JSON.stringify({ items }) },
    token,
  );
}

export function postReturn(token: string, id: number): Promise<ReturnDetail> {
  return request<ReturnDetail>(`/material-returns/${id}/post`, { method: 'POST' }, token);
}

export function cancelReturn(
  token: string,
  id: number,
  reason: string,
): Promise<ReturnDetail> {
  return request<ReturnDetail>(
    `/material-returns/${id}/cancel`,
    { method: 'POST', body: JSON.stringify({ reason }) },
    token,
  );
}


/* Receipt Advices (SRA) */

export function getReceiptAdvices(
  token: string,
  page = 1,
  search = '',
  status: string | null = null,
): Promise<DocumentList<ReceiptAdviceSummary>> {
  return request<DocumentList<ReceiptAdviceSummary>>(
    `/receipt-advices?${listQuery(page, search, status)}`,
    {},
    token,
  );
}

export function getReceiptAdviceOptions(token: string): Promise<ReceiptAdviceOptions> {
  return request<ReceiptAdviceOptions>('/receipt-advices/options', {}, token);
}

export function getReceiptAdvice(token: string, id: number): Promise<ReceiptAdviceDetail> {
  return request<ReceiptAdviceDetail>(`/receipt-advices/${id}`, {}, token);
}

export function createReceiptAdvice(token: string, input: SraInput): Promise<ReceiptAdviceDetail> {
  return request<ReceiptAdviceDetail>('/receipt-advices', { method: 'POST', body: JSON.stringify(input) }, token);
}

export function submitReceiptAdvice(token: string, id: number): Promise<ReceiptAdviceDetail> {
  return request<ReceiptAdviceDetail>(`/receipt-advices/${id}/submit`, { method: 'POST' }, token);
}

export function verifyReceiptAdvice(token: string, id: number, input: VerifyInput): Promise<ReceiptAdviceDetail> {
  return request<ReceiptAdviceDetail>(`/receipt-advices/${id}/verify`, { method: 'POST', body: JSON.stringify(input) }, token);
}

export function startReceiptAdviceInspection(token: string, id: number, input: InspectionStartInput): Promise<ReceiptAdviceDetail> {
  return request<ReceiptAdviceDetail>(`/receipt-advices/${id}/start-inspection`, { method: 'POST', body: JSON.stringify(input) }, token);
}

export function recordReceiptAdviceInspection(token: string, id: number, input: InspectionRecordInput): Promise<ReceiptAdviceDetail> {
  return request<ReceiptAdviceDetail>(`/receipt-advices/${id}/record-inspection`, { method: 'POST', body: JSON.stringify(input) }, token);
}

export function cancelReceiptAdvice(token: string, id: number, reason: string): Promise<ReceiptAdviceDetail> {
  return request<ReceiptAdviceDetail>(`/receipt-advices/${id}/cancel`, { method: 'POST', body: JSON.stringify({ reason }) }, token);
}

/* Goods Received Notes */

export function getGrns(
  token: string,
  page = 1,
  search = '',
  status: string | null = null,
): Promise<DocumentList<GoodsReceivedNoteSummary>> {
  return request<DocumentList<GoodsReceivedNoteSummary>>(
    `/goods-received-notes?${listQuery(page, search, status)}`,
    {},
    token,
  );
}

export function getGrnOptions(token: string): Promise<GrnOptions> {
  return request<GrnOptions>('/goods-received-notes/options', {}, token);
}

export function getGrn(token: string, id: number): Promise<GoodsReceivedNoteDetail> {
  return request<GoodsReceivedNoteDetail>(`/goods-received-notes/${id}`, {}, token);
}

export function createGrn(token: string, input: { sra_id: number; quality_inspection_id?: number; received_date?: string }): Promise<GoodsReceivedNoteDetail> {
  return request<GoodsReceivedNoteDetail>('/goods-received-notes', { method: 'POST', body: JSON.stringify(input) }, token);
}

export function postGrn(token: string, id: number): Promise<GoodsReceivedNoteDetail> {
  return request<GoodsReceivedNoteDetail>(`/goods-received-notes/${id}/post`, { method: 'POST' }, token);
}

export function cancelGrn(token: string, id: number, reason: string): Promise<GoodsReceivedNoteDetail> {
  return request<GoodsReceivedNoteDetail>(`/goods-received-notes/${id}/cancel`, { method: 'POST', body: JSON.stringify({ reason }) }, token);
}

export function reverseGrn(token: string, id: number, reason: string): Promise<GoodsReceivedNoteDetail> {
  return request<GoodsReceivedNoteDetail>(`/goods-received-notes/${id}/reverse`, { method: 'POST', body: JSON.stringify({ reason }) }, token);
}

/* Supplier Returns */

export function getSupplierReturns(
  token: string,
  page = 1,
  search = '',
  status: string | null = null,
): Promise<DocumentList<SupplierReturnSummary>> {
  return request<DocumentList<SupplierReturnSummary>>(
    `/supplier-returns?${listQuery(page, search, status)}`,
    {},
    token,
  );
}

export function getSupplierReturnOptions(token: string): Promise<SupplierReturnOptions> {
  return request<SupplierReturnOptions>('/supplier-returns/options', {}, token);
}

export function getSupplierReturn(token: string, id: number): Promise<SupplierReturnDetail> {
  return request<SupplierReturnDetail>(`/supplier-returns/${id}`, {}, token);
}

export function createSupplierReturn(token: string, input: SupplierReturnInput): Promise<SupplierReturnDetail> {
  return request<SupplierReturnDetail>('/supplier-returns', { method: 'POST', body: JSON.stringify(input) }, token);
}

export function postSupplierReturn(token: string, id: number): Promise<SupplierReturnDetail> {
  return request<SupplierReturnDetail>(`/supplier-returns/${id}/post`, { method: 'POST' }, token);
}

export function cancelSupplierReturn(token: string, id: number, reason: string): Promise<SupplierReturnDetail> {
  return request<SupplierReturnDetail>(`/supplier-returns/${id}/cancel`, { method: 'POST', body: JSON.stringify({ reason }) }, token);
}

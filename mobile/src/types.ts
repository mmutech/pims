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

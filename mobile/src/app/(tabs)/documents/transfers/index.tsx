import { useRouter } from 'expo-router';
import { Truck } from 'lucide-react-native';
import { DocumentsList } from '../../../../components/DocumentsList';
import { route } from '../../../../components/DistributionUi';
import { getTransfers } from '../../../../api';
import type { TransferSummary } from '../../../../types';

const FILTERS = [
  { label: 'All', value: null },
  { label: 'Draft', value: 'draft' },
  { label: 'Approved', value: 'approved' },
  { label: 'In transit', value: 'in_transit' },
  { label: 'Received', value: 'partially_received' },
  { label: 'Completed', value: 'completed' },
];

export default function TransfersScreen() {
  const router = useRouter();

  return (
    <DocumentsList<TransferSummary>
      eyebrow="DISTRIBUTION"
      title="Stock transfers"
      subtitle="Move stock between warehouses with dispatch and receipt control."
      icon={<Truck size={21} color="#FFFFFF" strokeWidth={2} />}
      summaryTitle="Transfer register"
      summarySubtitle="Dispatches, receipts and discrepancies"
      filters={FILTERS}
      fetchPage={getTransfers}
      create={{
        label: 'New stock transfer',
        href: '/documents/transfers/new',
      }}
      emptyTitle="No stock transfers yet"
      emptyCopy="Create a transfer to rebalance stock between warehouses."
      card={(transfer) => ({
        document: transfer.document_number,
        status: transfer.status,
        title: `${transfer.source_warehouse?.name ?? 'Source'} to ${
          transfer.destination_warehouse?.name ?? 'Destination'
        }`,
        subtitle: transfer.reason,
        meta: `${transfer.item_count} line${
          transfer.item_count === 1 ? '' : 's'
        }${transfer.required_by ? ` · required by ${transfer.required_by}` : ''}`,
        hint: transfer.can_dispatch
          ? 'Dispatch stock →'
          : transfer.can_receive
            ? 'Receive stock →'
            : transfer.can_resolve_discrepancy
              ? 'Resolve discrepancies →'
              : transfer.can_submit
                ? 'Submit for approval →'
                : 'Open transfer →',
      })}
      onOpen={(transfer) =>
        router.push(route(`/documents/transfers/${transfer.id}`))
      }
    />
  );
}
import { useRouter } from 'expo-router';
import { ClipboardCheck } from 'lucide-react-native';
import { DocumentsList } from '../../../components/DocumentsList';
import { route } from '../../../components/DistributionUi';
import { getReceiptAdvices } from '../../../api';
import type { ReceiptAdviceSummary } from '../../../types';

const FILTERS = [
  { label: 'All', value: null },
  { label: 'Draft', value: 'draft' },
  { label: 'Pending verify', value: 'pending_verification' },
  { label: 'Verified', value: 'verified' },
  { label: 'Pending inspection', value: 'pending_inspection' },
  { label: 'Inspected', value: 'inspected' },
];

export default function ReceiptAdvicesScreen() {
  const router = useRouter();

  return (
    <DocumentsList<ReceiptAdviceSummary>
      eyebrow="RECEIVING"
      title="Receipt advices"
      subtitle="Record supplier deliveries and verify what arrived."
      icon={<ClipboardCheck size={21} color="#FFFFFF" strokeWidth={2} />}
      summaryTitle="SRA register"
      summarySubtitle="Supplier deliveries awaiting verification and inspection"
      filters={FILTERS}
      fetchPage={getReceiptAdvices}
      create={{ label: 'New receipt advice', href: '/receiving/receipt-advices/new' }}
      emptyTitle="No receipt advices yet"
      emptyCopy="Create an SRA when a supplier delivery arrives."
      card={(item) => ({
        document: item.document_number,
        status: item.status,
        title: item.purchase_order?.document_number ?? 'No purchase order',
        subtitle: [item.supplier?.name, item.warehouse?.name].filter(Boolean).join(' • ') || 'Receipt advice',
        meta: [`${item.item_count} line${item.item_count === 1 ? '' : 's'}`, item.delivery_note_number ? `DN ${item.delivery_note_number}` : null]
          .filter(Boolean)
          .join(' • '),
        hint: item.can_verify
          ? 'Verify delivery →'
          : item.can_start_inspection
            ? 'Start inspection →'
            : item.can_create_grn
              ? 'Ready for GRN →'
              : 'Open receipt advice →',
      })}
      onOpen={(item) => router.push(route(`/receiving/receipt-advices/${item.id}`))}
    />
  );
}

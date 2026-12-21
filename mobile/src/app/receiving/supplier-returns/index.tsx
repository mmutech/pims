import { useRouter } from 'expo-router';
import { RotateCcw } from 'lucide-react-native';
import { DocumentsList } from '../../../components/DocumentsList';
import { route } from '../../../components/DistributionUi';
import { getSupplierReturns } from '../../../api';
import type { SupplierReturnSummary } from '../../../types';

const FILTERS = [
  { label: 'All', value: null },
  { label: 'Draft', value: 'draft' },
  { label: 'Posted', value: 'posted' },
  { label: 'Cancelled', value: 'cancelled' },
];

export default function SupplierReturnsScreen() {
  const router = useRouter();

  return (
    <DocumentsList<SupplierReturnSummary>
      eyebrow="RECEIVING"
      title="Supplier returns"
      subtitle="Return faulty or rejected goods to suppliers."
      icon={<RotateCcw size={21} color="#FFFFFF" strokeWidth={2} />}
      summaryTitle="Supplier return register"
      summarySubtitle="Returns raised against goods received notes"
      filters={FILTERS}
      fetchPage={getSupplierReturns}
      create={{ label: 'New supplier return', href: '/receiving/supplier-returns/new' }}
      emptyTitle="No supplier returns yet"
      emptyCopy="Create a supplier return when goods need to go back to the supplier."
      card={(item) => ({
        document: item.document_number,
        status: item.status,
        title: item.supplier?.name ?? 'Supplier',
        subtitle: [item.grn?.document_number, item.warehouse?.name].filter(Boolean).join(' • ') || 'Supplier return',
        meta: [item.reason, `${item.item_count} line${item.item_count === 1 ? '' : 's'}`].filter(Boolean).join(' • '),
        hint: item.can_post ? 'Post return →' : 'Open supplier return →',
      })}
      onOpen={(item) => router.push(route(`/receiving/supplier-returns/${item.id}`))}
    />
  );
}

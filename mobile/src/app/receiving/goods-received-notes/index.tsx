import { useRouter } from 'expo-router';
import { PackagePlus } from 'lucide-react-native';
import { DocumentsList } from '../../../components/DocumentsList';
import { route } from '../../../components/DistributionUi';
import { getGrns } from '../../../api';
import type { GoodsReceivedNoteSummary } from '../../../types';

const FILTERS = [
  { label: 'All', value: null },
  { label: 'Draft', value: 'draft' },
  { label: 'Posted', value: 'posted' },
  { label: 'Cancelled', value: 'cancelled' },
  { label: 'Reversed', value: 'reversed' },
];

export default function GrnsScreen() {
  const router = useRouter();

  return (
    <DocumentsList<GoodsReceivedNoteSummary>
      eyebrow="RECEIVING"
      title="Goods received notes"
      subtitle="Post accepted deliveries into inventory."
      icon={<PackagePlus size={21} color="#FFFFFF" strokeWidth={2} />}
      summaryTitle="GRN register"
      summarySubtitle="Accepted stock receipts and reversals"
      filters={FILTERS}
      fetchPage={getGrns}
      create={{ label: 'New GRN', href: '/receiving/goods-received-notes/new' }}
      emptyTitle="No goods received notes yet"
      emptyCopy="Create a GRN from a verified or inspected receipt advice."
      card={(item) => ({
        document: item.document_number,
        status: item.status,
        title: item.purchase_order?.document_number ?? item.sra?.document_number ?? 'Goods receipt',
        subtitle: [item.supplier?.name, item.warehouse?.name].filter(Boolean).join(' • ') || 'GRN',
        meta: `${item.item_count} line${item.item_count === 1 ? '' : 's'}`,
        hint: item.can_post ? 'Post to stock →' : item.can_reverse ? 'Reverse if needed →' : 'Open GRN →',
      })}
      onOpen={(item) => router.push(route(`/receiving/goods-received-notes/${item.id}`))}
    />
  );
}

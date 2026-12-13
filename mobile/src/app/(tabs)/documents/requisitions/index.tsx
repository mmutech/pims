import { useRouter } from 'expo-router';
import { ClipboardList } from 'lucide-react-native';
import { DocumentsList } from '../../../../components/DocumentsList';
import { route } from '../../../../components/DistributionUi';
import { getRequisitions } from '../../../../api';
import type { RequisitionSummary } from '../../../../types';

const FILTERS = [
  { label: 'All', value: null },
  { label: 'Draft', value: 'draft' },
  { label: 'Submitted', value: 'submitted' },
  { label: 'Approved', value: 'approved' },
  { label: 'Reserved', value: 'reserved' },
];

export default function RequisitionsScreen() {
  const router = useRouter();

  return (
    <DocumentsList<RequisitionSummary>
      eyebrow="DISTRIBUTION"
      title="Material requisitions"
      subtitle="Requests for stock from your destination warehouses."
      icon={<ClipboardList size={21} color="#FFFFFF" strokeWidth={2} />}
      summaryTitle="Requisition register"
      summarySubtitle="Drafts, approvals and reservations"
      filters={FILTERS}
      fetchPage={getRequisitions}
      create={{
        label: 'New requisition',
        href: '/documents/requisitions/new',
      }}
      emptyTitle="No requisitions yet"
      emptyCopy="Raise a requisition to request stock for a department or project."
      card={(requisition) => ({
        document: requisition.document_number,
        status: requisition.status,
        title:
          requisition.destination_warehouse?.name ?? 'Destination warehouse',
        subtitle: [
          requisition.requesting_department?.name,
          requisition.priority ? `${requisition.priority} priority` : null,
        ]
          .filter(Boolean)
          .join(' · '),
        meta: `${requisition.item_count} line${
          requisition.item_count === 1 ? '' : 's'
        }${requisition.required_by ? ` · required by ${requisition.required_by}` : ''}`,
        hint: requisition.can_submit
          ? 'Submit for approval →'
          : requisition.can_reserve
            ? 'Reserve stock →'
            : 'Open requisition →',
      })}
      onOpen={(requisition) =>
        router.push(route(`/documents/requisitions/${requisition.id}`))
      }
    />
  );
}
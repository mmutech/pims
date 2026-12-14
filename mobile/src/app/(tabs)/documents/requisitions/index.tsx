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
      subtitle="Requests for stock for a department or project."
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
      card={(requisition) => {
        const warehouseNames = requisition.destinations
          .map((d) => d.warehouse?.name)
          .filter((name): name is string => Boolean(name));
        const destinationText = requisition.can_view_destination_warehouse
          ? warehouseNames.length > 0
            ? warehouseNames.join(', ')
            : (requisition.destination_warehouse?.name ?? 'Warehouse pending')
          : null;

        return {
          document: requisition.document_number,
          status: requisition.status,
          title:
            requisition.requesting_department?.name ?? requisition.purpose,
          subtitle: [
            destinationText,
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
        };
      }}
      onOpen={(requisition) =>
        router.push(route(`/documents/requisitions/${requisition.id}`))
      }
    />
  );
}
import { useRouter } from 'expo-router';
import { Undo2 } from 'lucide-react-native';
import { DocumentsList } from '../../../../components/DocumentsList';
import { route } from '../../../../components/DistributionUi';
import { getReturns } from '../../../../api';
import type { ReturnSummary } from '../../../../types';

const FILTERS = [
  { label: 'All', value: null },
  { label: 'Draft', value: 'draft' },
  { label: 'Inspection', value: 'pending_inspection' },
  { label: 'Assessed', value: 'assessed' },
  { label: 'Posted', value: 'posted' },
];

export default function ReturnsScreen() {
  const router = useRouter();

  return (
    <DocumentsList<ReturnSummary>
      eyebrow="DISTRIBUTION"
      title="Material returns"
      subtitle="Return surplus or damaged material back into the warehouse."
      icon={<Undo2 size={21} color="#FFFFFF" strokeWidth={2} />}
      summaryTitle="Return register"
      summarySubtitle="Assessments, dispositions and restocking"
      filters={FILTERS}
      fetchPage={getReturns}
      // create={{
      //   label: 'New material return',
      //   href: '/documents/returns/new',
      // }}
      emptyTitle="No material returns yet"
      emptyCopy="Returns are raised against posted stock issues."
      card={(item) => ({
        document: item.document_number,
        status: item.status,
        title: item.original_issue
          ? `Against ${item.original_issue.document_number}`
          : 'Original issue unavailable',
        subtitle: item.warehouse?.name ?? 'Return warehouse',
        meta: [
          item.return_type.replaceAll('_', ' '),
          `${item.item_count} line${item.item_count === 1 ? '' : 's'}`,
          item.reason,
        ]
          .filter(Boolean)
          .join(' · '),
        hint: item.can_assess
          ? 'Assess returned material →'
          : item.can_post
            ? 'Post return →'
            : 'Open return →',
      })}
      onOpen={(item) => router.push(route(`/documents/returns/${item.id}`))}
    />
  );
}
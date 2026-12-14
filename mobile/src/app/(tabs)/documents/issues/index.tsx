import { useRouter } from 'expo-router';
import { PackageCheck } from 'lucide-react-native';
import { DocumentsList } from '../../../../components/DocumentsList';
import { route } from '../../../../components/DistributionUi';
import { getIssues } from '../../../../api';
import type { IssueSummary } from '../../../../types';

const FILTERS = [
  { label: 'All', value: null },
  { label: 'Draft', value: 'draft' },
  { label: 'Posted', value: 'posted' },
  { label: 'Reversed', value: 'reversed' },
  { label: 'Cancelled', value: 'cancelled' },
];

export default function IssuesScreen() {
  const router = useRouter();

  return (
    <DocumentsList<IssueSummary>
      eyebrow="DISTRIBUTION"
      title="Stock issues"
      subtitle="Stock handed to requesters against approved requisitions."
      icon={<PackageCheck size={21} color="#FFFFFF" strokeWidth={2} />}
      summaryTitle="Issue register"
      summarySubtitle="Drafts, posted issues and acknowledgements"
      filters={FILTERS}
      fetchPage={getIssues}
      // create={{
      //   label: 'New stock issue',
      //   href: '/documents/issues/new',
      // }}
      emptyTitle="No stock issues yet"
      emptyCopy="Issues are raised from approved requisitions with reserved stock."
      card={(issue) => ({
        document: issue.document_number,
        status: issue.status,
        title: issue.warehouse?.name ?? 'Issuing warehouse',
        subtitle: issue.issued_to
          ? `Issued to ${issue.issued_to.name}`
          : 'Recipient pending',
        meta: [
          issue.requisition
            ? `Requisition ${issue.requisition.document_number}`
            : null,
          `${issue.item_count} line${issue.item_count === 1 ? '' : 's'}`,
          issue.acknowledged ? 'Acknowledged' : null,
        ]
          .filter(Boolean)
          .join(' · '),
        hint: issue.can_post
          ? 'Post issue →'
          : issue.can_acknowledge
            ? 'Acknowledge receipt →'
            : 'Open issue →',
      })}
      onOpen={(issue) => router.push(route(`/documents/issues/${issue.id}`))}
    />
  );
}
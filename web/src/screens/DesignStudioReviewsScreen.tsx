'use client';

import { ClipboardCheck } from 'lucide-react';
import type { ReactNode } from 'react';

import { useDesignStudioComponents, useDesignStudioTexts } from '../provider/DesignStudioProvider';

export interface DesignStudioReviewsScreenProps {
  /** One line under the title (default: the text `reviewsDescription`). */
  description?: ReactNode;
  /** Text of the empty state (default: the text `reviewsEmptyDescription`). */
  emptyDescription?: ReactNode;
}

/** Reviews linked to boards (empty for now: review documents come with a later step of the studio). */
export const DesignStudioReviewsScreen = ({
  description,
  emptyDescription,
}: DesignStudioReviewsScreenProps) => {
  const { PageHeader, StatusCallout } = useDesignStudioComponents();
  const texts = useDesignStudioTexts();
  return (
    <>
      <PageHeader title={texts.reviewsTitle} description={description ?? texts.reviewsDescription} />
      <StatusCallout
        icon={ClipboardCheck}
        title={texts.reviewsEmptyTitle}
        description={emptyDescription ?? texts.reviewsEmptyDescription}
      />
    </>
  );
};

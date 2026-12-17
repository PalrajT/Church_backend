<?php

namespace App\Observers;

use App\Models\Settings\EmailTemplate;
use Illuminate\Support\Facades\Log;

class EmailTemplateObserver
{
    /**
     * Auto-generate ref_no when a new user-created email template is created without one.
     * Format: UTMPL 001, UTMPL 002, ...
     */
    public function created(EmailTemplate $template): void
    {
        if (empty($template->ref_no)) {
            $maxRef = (int) EmailTemplate::withTrashed()
                ->where('is_manual_create', true)
                ->where('ref_no', 'LIKE', 'UTMPL%')
                ->selectRaw("MAX(CAST(TRIM(REPLACE(ref_no, 'UTMPL', '')) AS UNSIGNED)) as max_ref")
                ->value('max_ref');

            $nextRef = $maxRef > 0 ? $maxRef + 1 : 1;
            $generatedRef = 'UTMPL '.str_pad((string) $nextRef, 3, '0', STR_PAD_LEFT);

            $template->ref_no = $generatedRef;
            $template->saveQuietly();

            Log::info('Auto-generated email template ref_no', [
                'template_id' => $template->id,
                'ref_no' => $generatedRef,
            ]);
        }
    }
}

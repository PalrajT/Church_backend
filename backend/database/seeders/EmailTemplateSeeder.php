<?php

namespace Database\Seeders;

use App\Enums\EmailTemplateRef;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EmailTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $now = now()->format('Y-m-d H:i:s');

        $templates = [
            [
                'ref_no' => EmailTemplateRef::PaymentReceipt->value, // ETMPL 003 - Payment Link
                'name' => 'Payment Link',
                'template_content' => $this->wrapHtml('<p>Dear [[PARENT_NAME]],</p><p>Please use the link below to complete the payment for [[STUDENT_NAME]]:</p><p><a href="[[INVOICE_PAYMENT_LINK]]">Pay Now</a></p>'),
            ],
            [
                'ref_no' => EmailTemplateRef::DataConfirmationFHC->value, // ETMPL 006 - Non-Catholic School Confirmation (FHC)
                'name' => 'Non-Catholic School Confirmation',
                'template_content' => $this->wrapHtml('<p>Dear [[PARENT_NAME]],</p><p>Thank you for registering [[STUDENT_FIRST_NAME]] for [[SACRAMENT_TYPE]].</p>'),
            ],
            [
                'ref_no' => EmailTemplateRef::DataConfirmationConf->value, // ETMPL 009 - Catholic School Confirmation (Conf)
                'name' => 'Catholic School Confirmation',
                'template_content' => $this->wrapHtml('<p>Dear [[PARENT_NAME]],</p><p>Thank you for registering [[STUDENT_FIRST_NAME]] for [[SACRAMENT_TYPE]].</p>'),
            ],
            [
                'ref_no' => EmailTemplateRef::EmptyBulkEmail->value, // ETMPL 119 - Empty Bulk Email
                'name' => 'Empty Bulk Email',
                'template_content' => $this->wrapHtml('<p>Dear [[PARENT_NAME]],</p><p></p>'),
            ],
            [
                'ref_no' => EmailTemplateRef::ContributionInvoice->value, // ETMPL 128 - Payment Receipt
                'name' => 'Payment Receipt',
                'template_content' => $this->wrapHtml('<p>Dear [[PARENT_NAME]],</p><p>Thank you. Your payment for [[STUDENT_NAME]] has been received.</p>'),
            ],
            [
                'ref_no' => EmailTemplateRef::EmptyTemplate->value, // ETMPL 167 - Empty Master Template (used for Create New)
                'name' => 'Empty Template',
                'template_content' => $this->wrapHtml('<p>Dear [[PARENT_NAME]],</p><p></p>'),
            ],
            [
                'ref_no' => EmailTemplateRef::SacramentalRegistration21->value, // ETMPL 172 - Certificate First Time Reject
                'name' => 'Certificate First Time Reject',
                'template_content' => $this->wrapHtml('<p>Dear [[PARENT_NAME]],</p><p>Please re-submit the baptism certificate for [[STUDENT_NAME]].</p>'),
            ],
            [
                'ref_no' => EmailTemplateRef::SacramentalRegistration22->value, // ETMPL 173 - Certificate Second Time Reject
                'name' => 'Certificate Second Time Reject',
                'template_content' => $this->wrapHtml('<p>Dear [[PARENT_NAME]],</p><p>Please re-submit a valid baptism certificate for [[STUDENT_NAME]].</p>'),
            ],
            [
                'ref_no' => EmailTemplateRef::ContributionDeclined->value, // ETMPL 183 - Contribution Pay Later / Declined
                'name' => 'Contribution Pay Later Means',
                'template_content' => $this->wrapHtml('<p>Dear [[PARENT_NAME]],</p><p>Thank you for registering [[STUDENT_NAME]].</p>'),
            ],
            [
                'ref_no' => EmailTemplateRef::DataConfEnniskerry->value, // ETMPL 184 - Data Confirmation Enniskerry Parish
                'name' => 'Data Confirmation Enniskerry',
                'template_content' => $this->wrapHtml('<p>Dear [[PARENT_NAME]],</p><p>Thank you for registering [[STUDENT_FIRST_NAME]] with Enniskerry Parish.</p>'),
            ],
            [
                'ref_no' => EmailTemplateRef::BaptCertRecieved->value, // ETMPL 185 - Baptism Certificate Re-submit Thank You
                'name' => 'Baptism Certificate Re-submit Thank You',
                'template_content' => $this->wrapHtml('<p>Dear [[PARENT_NAME]],</p><p>Thank you for re-submitting the baptism certificate for [[STUDENT_NAME]].</p>'),
            ],
            [
                'ref_no' => EmailTemplateRef::StudentTeacherReport->value, // ETMPL 186 - Student Teacher Report
                'name' => 'Student Teacher Report',
                'template_content' => $this->wrapHtml('<p>Dear Teacher,</p><p>Please find the student report attached.</p>'),
            ],
        ];

        foreach ($templates as $template) {
            DB::connection('mysql_main')->table('email_templates')->updateOrInsert(
                ['ref_no' => $template['ref_no']],
                [
                    'name' => $template['name'],
                    'status' => 'active',
                    'is_manual_create' => false,
                    'apply_module' => null,
                    'template_content' => $template['template_content'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }

    private function wrapHtml(string $body): string
    {
        return '<div style="font-family: Arial, sans-serif; color: #333; max-width: 650px; margin: 0 auto;">'
            .'<div style="border-bottom: 3px solid [[PRACTICE_COLOUR]]; padding-bottom: 12px; margin-bottom: 16px;">'
            .'<img src="[[PRACTICE_LOGO]]" alt="Parish Logo" style="max-height: 60px;" />'
            .'</div>'
            .$body
            .'<p style="margin-top: 24px;">Kind regards,<br/>[[COPYRIGT_NAME]]</p>'
            .'</div>';
    }
}

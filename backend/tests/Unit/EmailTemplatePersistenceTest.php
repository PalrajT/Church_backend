<?php

namespace Tests\Unit;

use App\Models\Settings\EmailTemplate;
use App\Services\Email\EmailService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

class EmailTemplatePersistenceTest extends BaseTestCase
{
    /**
     * Test that exact HTML source including doctype, styles, comments,
     * tables, attributes, unicode, apostrophes, quotes, and placeholders
     * is preserved with 100% fidelity through database persistence.
     */
    public function test_preserves_email_template_html_exactly_in_storage(): void
    {
        $this->markTestSkipped('Disabled: writes data to the database.');

        $complexHtml = <<<'HTML'
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>St. Valerie's & Holy Redeemer</title>
    <!--[if mso]>
    <style>table, td { font-family: Arial, sans-serif !important; }</style>
    <![endif]-->
    <style type="text/css">
        .email-body { background-color: #f4f5f7; margin: 0; padding: 20px; }
        .content-table { width: 100%; max-width: 600px; border-collapse: collapse; }
        .greeting { font-size: 16px; color: #333333; line-height: 1.6; }
    </style>
</head>
<body class="email-body">
    <!-- Main Email Container -->
    <table role="presentation" class="content-table" align="center" border="0" cellpadding="0" cellspacing="0">
        <tr>
            <td style="background-color: #2c3e50; padding: 20px 30px; text-align: left;">
                <img src="https://example.com/logo.png" alt="Church Logo & Emblem" width="120" height="40" style="display:block;border:0;">
            </td>
        </tr>
        <tr>
            <td style="background-color: #ffffff; padding: 30px;">
                <p class="greeting">Hi [[MOTHER_FIRST_NAME]], [[MOTHER_SURNAME]], [[PARENT_NAME]],</p>
                <p>Thank you for registering for the <strong>Sacramental Programme</strong> — "St. Valerie's & Holy Redeemer".</p>
                <p>O'Connor & Sons' contribution fee is <em>€50.00</em>.</p>
                <!-- Nested Action Table -->
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin: 25px 0;">
                    <tr>
                        <td align="center" bgcolor="#28a745" style="border-radius: 4px;">
                            <a href="[[CONTRIBUTION_URL]]" target="_blank" style="font-size: 15px; font-weight: bold; color: #ffffff; text-decoration: none; padding: 12px 24px; display: inline-block;">
                                Make a Voluntary Contribution &rarr;
                            </a>
                        </td>
                    </tr>
                </table>
                <p>Kindest regards,<br>Parish Office</p>
            </td>
        </tr>
        <tr>
            <td style="padding: 15px 30px; background-color: #f8f9fa; font-size: 12px; color: #6c757d; text-align: center;">
                &copy; [[COPY_YEAR]] [[COPYRIGHT_NAME]]. All rights reserved.
            </td>
        </tr>
    </table>
</body>
</html>
HTML;

        $refNo = 'TEST_ETMPL_REGRESSION_'.uniqid();
        $template = EmailTemplate::create([
            'ref_no' => $refNo,
            'name' => 'Regression Test Template — O\'Connor & St. Valerie',
            'status' => 'active',
            'template_content' => $complexHtml,
        ]);

        try {
            $fresh = EmailTemplate::findOrFail($template->id);

            // 1. Verify exact string byte-for-byte fidelity
            $this->assertSame(
                $complexHtml,
                $fresh->template_content,
                'Stored HTML must match original input string exactly without encoding or truncation.'
            );

            // 2. Verify specific components were not stripped or altered
            $this->assertStringContainsString('<!DOCTYPE html>', $fresh->template_content);
            $this->assertStringContainsString('<!--[if mso]>', $fresh->template_content);
            $this->assertStringContainsString('<!-- Main Email Container -->', $fresh->template_content);
            $this->assertStringContainsString('.email-body { background-color: #f4f5f7;', $fresh->template_content);
            $this->assertStringContainsString('O\'Connor & Sons\'', $fresh->template_content);
            $this->assertStringContainsString('&rarr;', $fresh->template_content);
            $this->assertStringContainsString('[[MOTHER_FIRST_NAME]]', $fresh->template_content);
            $this->assertStringContainsString('[[CONTRIBUTION_URL]]', $fresh->template_content);
        } finally {
            $template->forceDelete();
        }
    }

    /**
     * Test placeholder replacement safely escapes dynamic input
     * while preserving template HTML and authorized HTML buttons/links.
     */
    public function test_placeholder_replacement_escapes_dynamic_values_and_preserves_html_tokens(): void
    {
        $rawTemplate = '<p>Dear [[PARENT_NAME]],</p><p>Child: [[CHILD_NAME]]</p><div>[[CONTRIBUTION_BUTTON]]</div>';

        $variables = [
            'PARENT_NAME' => 'Mary & "Bob" <script>alert("xss")</script>',
            'CHILD_NAME' => 'Timmy O\'Connor',
            'CONTRIBUTION_BUTTON' => '<a href="https://example.com/pay" style="color:red;">Pay Now</a>',
        ];

        $rendered = EmailService::renderTemplate($rawTemplate, $variables);

        // Untrusted text values must be properly escaped
        $this->assertStringContainsString('Mary &amp; &quot;Bob&quot; &lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $rendered);
        $this->assertStringNotContainsString('<script>', $rendered);
        $this->assertStringContainsString('Timmy O&#039;Connor', $rendered);

        // Authorized HTML tokens must remain valid executable HTML
        $this->assertStringContainsString('<a href="https://example.com/pay" style="color:red;">Pay Now</a>', $rendered);
    }
}

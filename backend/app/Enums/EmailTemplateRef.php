<?php

namespace App\Enums;

enum EmailTemplateRef: string
{
    case PaymentReceipt = 'ETMPL 003';
    case DataConfirmationFHC = 'ETMPL 006';
    case DataConfirmationConf = 'ETMPL 009';
    case EmptyBulkEmail = 'ETMPL 119';  
    case ContributionInvoice = 'ETMPL 128';
    case EmptyTemplate = 'ETMPL 167';
    // case AssignedForm41 = 'ETMPL 180';
    //case VoluntaryContribution = 'ETMPL 171';
    case SacramentalRegistration21 = 'ETMPL 172';
    case SacramentalRegistration22 = 'ETMPL 173';
    case ContributionDeclined = 'ETMPL 183';
    case DataConfEnniskerry = 'ETMPL 184';
    case BaptCertRecieved = 'ETMPL 185';
    case StudentTeacherReport = 'ETMPL 186';

    public function label(): string
    {
        return match ($this) {
            // Sent when the parent chooses Pay Now / payment is due (legend: payment link)
            self::PaymentReceipt => 'Payment Link',
            // Sent on non-Catholic school confirmation - FHC
            self::DataConfirmationFHC => 'Non-Catholic School Confirmation',
            // Sent on Catholic school confirmation - Conf
            self::DataConfirmationConf => 'Catholic School Confirmation',
            // Sent with the payment receipt (legend: payment receipt)
            self::ContributionInvoice => 'Payment Receipt',
            // Empty template for Create New Template
            self::EmptyTemplate => 'Empty Template',
            // Admin re-issues contribution payment link
            /*self::VoluntaryContribution => 'Re-Issue Contribution Link',*/
            // Certificate first time reject (legend: certificate first time reject)
            self::SacramentalRegistration21 => 'Certificate First Time Reject',
            // Certificate second time reject / resend (legend: certificate second time reject)
            self::SacramentalRegistration22 => 'Certificate Second Time Reject',
            //Enrolment dynamic form Payment link - if choosed Pay Later in Registration
            // self::AssignedForm41 => 'Enrolment Form',
            // Sent when user declines voluntary contribution / Pay Later (legend: Contribution pay later means)
            self::ContributionDeclined => 'Contribution Pay Later Means',
            // Data Confirmation For Enniskerry Parish
            self::DataConfEnniskerry => 'Data Confirmation Enniskerry',
            // Baptism certificate re-submit thank you (legend: baptism certificate re-submit thank you)
            self::BaptCertRecieved => 'Baptism Certificate Re-submit Thank You',
            // Student Teacher Report Mail
            self::StudentTeacherReport => 'Student Teacher Report',
        };
    }
}

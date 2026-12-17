<?php

namespace Database\Seeders;

use App\Models\Settings\ChurchFormConfig;
use App\Models\System\Church;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ChurchFormConfigSeeder extends Seeder
{
    public function run(): void
    {
        $churchNames = [
            'Enniskerry-Parish' => 'Enniskerry Parish',
            'St. Peter\'s Parish' => "St. Peter's Parish",
            'St. Fergal\'s Parish' => "St. Fergal's Parish",
            'Holy Redeemer Parish' => 'Holy Redeemer Parish',
        ];

        $churchModels = [];
        foreach ($churchNames as $slug => $name) {
            $churchModels[$slug] = Church::resolveChurch($name);
        }

        $all = array_merge(
            $this->enniskerryConfigs(),
            $this->stPetersConfigs(),
            $this->stFergalsConfigs(),
            $this->holyRedeemerConfigs()
        );

        foreach ($all as [$churchSlug, $sacrament, $data]) {
            ChurchFormConfig::updateOrCreate(
                ['churches_id' => $churchModels[$churchSlug]->id, 'sacrament' => $sacrament],
                $data
            );
        }
    }

    private function enniskerryConfigs(): array
    {
        return [
            ['Enniskerry-Parish', 'fhc', [
                'address_format' => 'structured',
                'show_home_school_toggle' => true,
                'show_teacher_field' => false,
                'school_widget_type' => 'dropdown',
                'father_name_required' => true,
                'mobile_maxlength' => 12,
                'show_baptised_catholic_field' => true,
                'baptism_other_variant' => 'simple',
                'force_baptism_other_option' => false,
                'show_parental_commitment' => true,
                'show_privacy_policy' => true,
                'privacy_policy_text' => 'Tick the box to confirm you are happy for ENNISKERRY Parish to hold your information in the Parish database.',
                'show_volunteer_help' => false,
                'volunteer_help_label' => null,
                'volunteer_help_hint' => null,
                'sacrament_conf_disfamily_mode' => 'hidden',
                'show_sacramental_preparation' => false,
                'show_volunteer_contribute' => false,
                'show_penance_reconciliation' => false,
                'show_received_fhc' => false,
                'step_layout' => [
                    ['title' => 'Child Details', 'fields' => ['child_firstname', 'child_surname', 'child_dob', 'mother_firstname', 'mother_surname', 'father_firstname', 'father_surname']],
                    ['title' => 'Contact Details', 'fields' => ['child_address1', 'child_address2', 'child_town', 'child_county', 'child_eircode', 'child_country', 'parent_mobile', 'parent_email']],
                    ['title' => 'School and Sacrament Details', 'fields' => ['home_schooled', 'child_school', 'school_name_other', 'child_catholic_school', 'child_daptism_place', 'child_baptised_other', 'child_baptism_date', 'baptism_certificate_file']],
                    ['title' => 'Consent', 'fields' => ['is_parental_commit', 'is_privacypolicy', 'signature']],
                ],
                'field_labels' => [
                    'child_firstname' => "Child's First Name",
                    'child_surname' => "Child's Last Name",
                    'child_dob' => 'Date of Birth',
                    'mother_firstname' => "Mother's First Name",
                    'mother_surname' => "Mother's Last Name",
                    'father_firstname' => "Father's First Name",
                    'father_surname' => "Father's Last Name",
                    'parent_mobile' => 'Mobile Number',
                    'parent_email' => 'Email Address',
                    'child_address1' => 'Street Address',
                    'child_address2' => 'Address Line 2',
                    'child_town' => 'City',
                    'child_county' => 'County',
                    'child_eircode' => 'Eircode',
                    'child_country' => 'Country',
                    'child_daptism_place' => 'Child was baptised in...',
                ],
            ]],
            ['Enniskerry-Parish', 'confirmation', [
                'address_format' => 'structured',
                'show_home_school_toggle' => true,
                'show_teacher_field' => false,
                'school_widget_type' => 'dropdown',
                'father_name_required' => true,
                'mobile_maxlength' => 12,
                'show_baptised_catholic_field' => true,
                'baptism_other_variant' => 'simple',
                'force_baptism_other_option' => false,
                'show_parental_commitment' => true,
                'show_privacy_policy' => true,
                'privacy_policy_text' => 'Tick the box to confirm you are happy for ENNISKERRY Parish to hold your information in the Parish database.',
                'show_volunteer_help' => false,
                'volunteer_help_label' => null,
                'volunteer_help_hint' => null,
                'sacrament_conf_disfamily_mode' => 'hidden',
                'show_sacramental_preparation' => false,
                'show_volunteer_contribute' => false,
                'show_penance_reconciliation' => true,
                'show_received_fhc' => true,
                'step_layout' => [
                    ['title' => 'Child Details', 'fields' => ['child_firstname', 'child_surname', 'child_dob', 'mother_firstname', 'mother_surname', 'father_firstname', 'father_surname']],
                    ['title' => 'Contact Details', 'fields' => ['child_address1', 'child_address2', 'child_town', 'child_county', 'child_eircode', 'child_country', 'parent_mobile', 'parent_email']],
                    ['title' => 'School and Baptism Details', 'fields' => ['home_schooled', 'child_school', 'school_name_other', 'child_catholic_school', 'child_daptism_place', 'child_baptised_other', 'child_baptism_date', 'baptism_certificate_file', 'is_penance_reconciliation', 'child_first_holy_communion']],
                    ['title' => 'Consent', 'fields' => ['is_parental_commit', 'is_privacypolicy', 'signature']],
                ],
                'field_labels' => [
                    'child_firstname' => "Child's First Name",
                    'child_surname' => "Child's Last Name",
                    'child_dob' => 'Date of Birth',
                    'mother_firstname' => "Mother's First Name",
                    'mother_surname' => "Mother's Last Name",
                    'father_firstname' => "Father's First Name",
                    'father_surname' => "Father's Last Name",
                    'parent_mobile' => 'Mobile Number',
                    'parent_email' => 'Email Address',
                    'child_address1' => 'Street Address',
                    'child_address2' => 'Address Line 2',
                    'child_town' => 'City',
                    'child_county' => 'County',
                    'child_eircode' => 'Eircode',
                    'child_country' => 'Country',
                    'child_daptism_place' => 'Child was baptised in...',
                ],
            ]],
        ];
    }

    private function stPetersConfigs(): array
    {
        return [
            ['St. Peter\'s Parish', 'fhc', [
                'address_format' => 'single_line',
                'show_home_school_toggle' => false,
                'show_teacher_field' => true,
                'school_widget_type' => 'dropdown',
                'father_name_required' => true,
                'mobile_maxlength' => 12,
                'show_baptised_catholic_field' => false,
                'baptism_other_variant' => 'full',
                'force_baptism_other_option' => true,
                'show_parental_commitment' => false,
                'show_privacy_policy' => true,
                'privacy_policy_text' => 'I agree that the parish may keep my contact details and contact me with church news and updates.',
                'show_volunteer_help' => true,
                'volunteer_help_label' => 'Would you like to be part of a planning group for Masses and the sacrament of First Holy Communion for your child?',
                'volunteer_help_hint' => null,
                'sacrament_conf_disfamily_mode' => 'conditional',
                'show_sacramental_preparation' => false,
                'show_volunteer_contribute' => true,
                'show_payment_choice' => true,
                'show_penance_reconciliation' => false,
                'show_received_fhc' => false,
                'step_layout' => [
                    ['title' => 'Child Details', 'fields' => ['child_firstname', 'child_surname', 'child_dob']],
                    ['title' => 'Baptism & School', 'fields' => ['child_daptism_place', 'child_baptised_other', 'child_state_region', 'baptism_church_email', 'child_baptism_date', 'baptism_certificate_file', 'child_school', 'school_name_other', 'child_teacher', 'teacher_name_other']],
                    ['title' => 'Parent and Contact Details', 'fields' => ['mother_firstname', 'mother_surname', 'father_firstname', 'father_surname', 'child_address1', 'parent_mobile', 'parent_email']],
                    ['title' => 'Consent', 'fields' => ['volunter_help', 'sacrament_conf_disfamily', 'payment_choice', 'is_privacypolicy', 'signature']],
                ],
                'field_labels' => [
                    'child_firstname' => "Child's First Name",
                    'child_surname' => "Child's Surname",
                    'child_dob' => "Child's Date of Birth",
                    'child_address1' => 'Your Postal Address',
                    'parent_mobile' => 'Your Phone Number',
                    'parent_email' => 'Email Address',
                    'child_teacher' => "Your child's Teacher",
                    'child_daptism_place' => 'Name of the Church where your child was Baptised',
                ],
            ]],
            ['St. Peter\'s Parish', 'confirmation', [
                'address_format' => 'single_line',
                'show_home_school_toggle' => false,
                'show_teacher_field' => true,
                'school_widget_type' => 'radio',
                'father_name_required' => true,
                'mobile_maxlength' => 12,
                'show_baptised_catholic_field' => false,
                'baptism_other_variant' => 'full',
                'force_baptism_other_option' => true,
                'show_parental_commitment' => false,
                'show_privacy_policy' => true,
                'privacy_policy_text' => 'I agree that the parish may keep my contact details and contact me with church news and updates.',
                'show_volunteer_help' => true,
                'volunteer_help_label' => 'Would you like to be part of a planning group for Masses and the sacrament of Confirmation for your child?',
                'volunteer_help_hint' => 'We hold monthly preparatory Masses during the year.',
                'sacrament_conf_disfamily_mode' => 'conditional',
                'show_sacramental_preparation' => false,
                'show_volunteer_contribute' => true,
                'show_payment_choice' => true,
                'show_penance_reconciliation' => false,
                'show_received_fhc' => false,
                'step_layout' => [
                    ['title' => 'Child Details', 'fields' => ['child_firstname', 'child_surname', 'child_dob']],
                    ['title' => 'Baptism & School', 'fields' => ['child_school', 'school_name_other', 'child_teacher', 'teacher_name_other', 'child_daptism_place', 'child_baptised_other', 'child_state_region', 'baptism_church_email', 'child_baptism_date', 'baptism_certificate_file']],
                    ['title' => 'Parent and Contact Details', 'fields' => ['mother_firstname', 'mother_surname', 'father_firstname', 'father_surname', 'child_address1', 'parent_mobile', 'parent_email']],
                    ['title' => 'Consent', 'fields' => ['volunter_help', 'sacrament_conf_disfamily', 'payment_choice', 'is_privacypolicy', 'signature']],
                ],
                'field_labels' => [
                    'child_firstname' => "Your child's First Name",
                    'child_surname' => "Your child's Surname",
                    'child_dob' => "Your child's Date of Birth",
                    'child_address1' => 'Your Postal Address',
                    'parent_mobile' => 'Your Phone Number',
                    'parent_email' => 'Your Email Address',
                    'child_teacher' => "Your child's Teacher",
                    'child_daptism_place' => 'Name the Church where your child was Baptised',
                ],
            ]],
        ];
    }

    private function stFergalsConfigs(): array
    {
        return [
            ['St. Fergal\'s Parish', 'fhc', [
                'address_format' => 'single_line',
                'show_home_school_toggle' => false,
                'show_teacher_field' => true,
                'school_widget_type' => 'dropdown',
                'father_name_required' => false,
                'mobile_maxlength' => 100,
                'show_baptised_catholic_field' => false,
                'baptism_other_variant' => 'full',
                'force_baptism_other_option' => false,
                'show_parental_commitment' => false,
                'show_privacy_policy' => false,
                'privacy_policy_text' => null,
                'show_volunteer_help' => true,
                'volunteer_help_label' => "Would you like to be part of a parents' group?",
                'volunteer_help_hint' => null,
                'sacrament_conf_disfamily_mode' => 'hidden',
                'show_sacramental_preparation' => true,
                'show_volunteer_contribute' => false,
                'show_penance_reconciliation' => false,
                'show_received_fhc' => false,
                'step_layout' => [
                    ['title' => 'Child Details', 'fields' => ['child_firstname', 'child_surname', 'child_dob']],
                    ['title' => 'Baptism & School', 'fields' => ['child_daptism_place', 'child_baptised_other', 'child_state_region', 'baptism_church_email', 'child_baptism_date', 'baptism_certificate_file', 'child_school', 'school_name_other', 'child_teacher', 'teacher_name_other']],
                    ['title' => 'Parent and Contact Details', 'fields' => ['mother_firstname', 'mother_surname', 'father_firstname', 'father_surname', 'child_address1', 'parent_mobile', 'parent_email']],
                    ['title' => 'Consent', 'fields' => ['volunter_help', 'sacramental_preparation', 'signature']],
                ],
                'field_labels' => [
                    'child_firstname' => "Your child's First Name",
                    'child_surname' => "Your child's Surname",
                    'child_dob' => "Your child's Date of Birth",
                    'child_address1' => 'Your Postal Address',
                    'parent_mobile' => 'Mobile/Phone Number',
                    'parent_email' => 'Your Email Address',
                    'child_teacher' => "Name of your child's Teacher",
                    'child_daptism_place' => 'Name of the church where your child was baptised',
                ],
            ]],
            ['St. Fergal\'s Parish', 'confirmation', [
                'address_format' => 'single_line',
                'show_home_school_toggle' => false,
                'show_teacher_field' => true,
                'school_widget_type' => 'dropdown',
                'father_name_required' => true,
                'mobile_maxlength' => 12,
                'show_baptised_catholic_field' => false,
                'baptism_other_variant' => 'full',
                'force_baptism_other_option' => false,
                'show_parental_commitment' => false,
                'show_privacy_policy' => false,
                'privacy_policy_text' => null,
                'show_volunteer_help' => true,
                'volunteer_help_label' => "Would you like to be part of a parents' group?",
                'volunteer_help_hint' => 'We hold preparatory Masses during the year.',
                'sacrament_conf_disfamily_mode' => 'conditional',
                'show_sacramental_preparation' => false,
                'show_volunteer_contribute' => false,
                'show_penance_reconciliation' => false,
                'show_received_fhc' => false,
                'step_layout' => [
                    ['title' => 'Child Details', 'fields' => ['child_firstname', 'child_surname', 'child_dob']],
                    ['title' => 'Baptism & School', 'fields' => ['child_school', 'school_name_other', 'child_teacher', 'teacher_name_other', 'child_daptism_place', 'child_baptised_other', 'child_state_region', 'baptism_church_email', 'child_baptism_date', 'baptism_certificate_file']],
                    ['title' => 'Parent and Contact Details', 'fields' => ['mother_firstname', 'mother_surname', 'father_firstname', 'father_surname', 'child_address1', 'parent_mobile', 'parent_email']],
                    ['title' => 'Consent', 'fields' => ['volunter_help', 'sacrament_conf_disfamily', 'is_privacypolicy', 'signature']],
                ],
                'field_labels' => [
                    'child_firstname' => "Your child's First Name",
                    'child_surname' => "Your child's Surname",
                    'child_dob' => "Your child's Date of Birth",
                    'child_address1' => 'Your Postal Address',
                    'parent_mobile' => 'Mobile/Phone Number',
                    'parent_email' => 'Your Email Address',
                    'child_teacher' => "Name of your child's Teacher",
                    'child_daptism_place' => 'Name of the church where your child was baptised',
                ],
            ]],
        ];
    }

    private function holyRedeemerConfigs(): array
    {
        return [
            ['Holy Redeemer Parish', 'fhc', [
                'address_format' => 'single_line',
                'show_home_school_toggle' => false,
                'show_teacher_field' => true,
                'school_widget_type' => 'dropdown',
                'father_name_required' => false,
                'mobile_maxlength' => 100,
                'show_baptised_catholic_field' => false,
                'baptism_other_variant' => 'full',
                'force_baptism_other_option' => false,
                'show_parental_commitment' => false,
                'show_privacy_policy' => false,
                'privacy_policy_text' => null,
                'show_volunteer_help' => true,
                'volunteer_help_label' => "Would you like to be part of a parents' group?",
                'volunteer_help_hint' => null,
                'sacrament_conf_disfamily_mode' => 'conditional',
                'show_sacramental_preparation' => false,
                'show_volunteer_contribute' => false,
                'show_payment_choice' => true,
                'show_penance_reconciliation' => false,
                'show_received_fhc' => false,
                'step_layout' => [
                    ['title' => 'Child Details', 'fields' => ['child_firstname', 'child_surname', 'child_dob']],
                    ['title' => 'Baptism & School', 'fields' => ['child_daptism_place', 'child_baptised_other', 'child_state_region', 'baptism_church_email', 'child_baptism_date', 'baptism_certificate_file', 'child_school', 'school_name_other', 'child_teacher', 'teacher_name_other']],
                    ['title' => 'Parent and Contact Details', 'fields' => ['mother_firstname', 'mother_surname', 'father_firstname', 'father_surname', 'child_address1', 'parent_mobile', 'parent_email']],
                    ['title' => 'Consent', 'fields' => ['volunter_help', 'sacrament_conf_disfamily', 'signature']],
                ],
                'field_labels' => [
                    'child_firstname' => "Your child's First Name",
                    'child_surname' => "Your child's Surname",
                    'child_dob' => "Your child's Date of Birth",
                    'child_address1' => 'Your Postal Address',
                    'parent_mobile' => 'Mobile/Phone Number',
                    'parent_email' => 'Your Email Address',
                    'child_teacher' => "Teacher's Name",
                    'child_daptism_place' => 'Name of the church where your child was Baptised',
                ],
            ]],
            ['Holy Redeemer Parish', 'confirmation', [
                'address_format' => 'single_line',
                'show_home_school_toggle' => false,
                'show_teacher_field' => true,
                'school_widget_type' => 'dropdown',
                'father_name_required' => true,
                'mobile_maxlength' => 100,
                'show_baptised_catholic_field' => false,
                'baptism_other_variant' => 'full',
                'force_baptism_other_option' => false,
                'show_parental_commitment' => false,
                'show_privacy_policy' => false,
                'privacy_policy_text' => null,
                'show_volunteer_help' => true,
                'volunteer_help_label' => "Would you like to be part of a parents' group?",
                'volunteer_help_hint' => 'We hold preparatory liturgies during the year.',
                'sacrament_conf_disfamily_mode' => 'conditional',
                'show_sacramental_preparation' => false,
                'show_volunteer_contribute' => false,
                'show_payment_choice' => true,
                'show_penance_reconciliation' => false,
                'show_received_fhc' => false,
                'step_layout' => [
                    ['title' => 'Child Details', 'fields' => ['child_firstname', 'child_surname', 'child_dob']],
                    ['title' => 'Baptism & School', 'fields' => ['child_school', 'school_name_other', 'child_teacher', 'teacher_name_other', 'child_daptism_place', 'child_baptised_other', 'child_state_region', 'baptism_church_email', 'child_baptism_date', 'baptism_certificate_file']],
                    ['title' => 'Parent and Contact Details', 'fields' => ['mother_firstname', 'mother_surname', 'father_firstname', 'father_surname', 'child_address1', 'parent_mobile', 'parent_email']],
                    ['title' => 'Consent', 'fields' => ['volunter_help', 'sacrament_conf_disfamily', 'is_privacypolicy', 'signature']],
                ],
                'field_labels' => [
                    'child_firstname' => "Your child's First Name",
                    'child_surname' => "Your child's Surname",
                    'child_dob' => "Your child's Date of Birth",
                    'child_address1' => 'Your Postal Address',
                    'parent_mobile' => 'Mobile/Phone Number',
                    'parent_email' => 'Your Email Address',
                    'child_teacher' => "Teacher's Name",
                    'child_daptism_place' => 'Name of the Church where your child was Baptised',
                ],
            ]],
        ];
    }
}

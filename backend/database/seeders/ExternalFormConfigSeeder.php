<?php

namespace Database\Seeders;

use App\Models\ExternalForm\ExternalFormConfig;
use Illuminate\Database\Seeder;

class ExternalFormConfigSeeder extends Seeder
{
    public function run(): void
    {
        $configs = array_merge(
            $this->enniskerryConfigs(),
            $this->stPetersConfigs(),
            $this->stFergalsConfigs(),
            $this->holyRedeemerConfigs()
        );

        foreach ($configs as [$churchName, $sacramentType, $fields, $formType, $formName]) {
            ExternalFormConfig::updateOrCreate(
                ['church_name' => $churchName, 'sacrament_type' => $sacramentType],
                ['fields' => $fields, 'form_type' => $formType, 'form_name' => $formName]
            );
        }
    }

    private function enniskerryConfigs(): array
    {
        return [
            ['Enniskerry Parish', 'fhc', $this->buildEnniskerryFhcFields(), 'forms', 'Voluntary Contribution'],
            ['Enniskerry Parish', 'confirmation', $this->buildEnniskerryConfirmationFields(), 'forms', 'Voluntary Contribution'],
        ];
    }

    private function stPetersConfigs(): array
    {
        return [
            ["St. Peter's Parish", 'fhc', $this->buildStPetersFhcFields(), 'forms', 'Voluntary Contribution'],
            ["St. Peter's Parish", 'confirmation', $this->buildStPetersConfirmationFields(), 'forms', 'Voluntary Contribution'],
        ];
    }

    private function stFergalsConfigs(): array
    {
        return [
            ["St. Fergal's Parish", 'fhc', $this->buildStFergalsFhcFields(), 'forms', 'Voluntary Contribution'],
            ["St. Fergal's Parish", 'confirmation', $this->buildStFergalsConfirmationFields(), 'forms', 'Voluntary Contribution'],
        ];
    }

    private function holyRedeemerConfigs(): array
    {
        return [
            ['Holy Redeemer Parish', 'fhc', $this->buildHolyRedeemerFhcFields(), 'forms', 'Voluntary Contribution'],
            ['Holy Redeemer Parish', 'confirmation', $this->buildHolyRedeemerConfirmationFields(), 'forms', 'Voluntary Contribution'],
        ];
    }

    private function field(string $key, string $label, string $type, string $section, int $page, bool $required, array $options = [], ?string $source = null): array
    {
        return array_merge([
            'key' => $key,
            'label' => $label,
            'type' => $type,
            'section' => $section,
            'page' => $page,
            'required' => $required,
        ], ! empty($options) ? ['options' => $options] : [], $source ? ['source' => $source] : []);
    }

    private function buildEnniskerryFhcFields(): array
    {
        return [
            $this->field('child_firstname', "Candidate's First Name", 'text', 'Candidate Details', 1, true),
            $this->field('child_surname', "Candidate's Last Name", 'text', 'Candidate Details', 1, true),
            $this->field('child_dob', 'Date of Birth', 'date', 'Candidate Details', 1, true),
            $this->field('mother_firstname', "Mother's First Name", 'text', 'Candidate Details', 1, true),
            $this->field('mother_surname', "Mother's Surname", 'text', 'Candidate Details', 1, true),
            $this->field('parent_first_name', "Father's First Name", 'text', 'Candidate Details', 1, true),
            $this->field('parent_surname', "Father's Surname", 'text', 'Candidate Details', 1, true),
            $this->field('child_address1', 'Street Address', 'text', 'Contact Details', 2, true),
            $this->field('child_address2', 'Address Line 2', 'text', 'Contact Details', 2, false),
            $this->field('child_town', 'City', 'text', 'Contact Details', 2, true),
            $this->field('child_county', 'County', 'text', 'Contact Details', 2, true),
            $this->field('child_eircode', 'Eircode', 'text', 'Contact Details', 2, false),
            $this->field('child_country', 'Country', 'text', 'Contact Details', 2, false),
            $this->field('parent_mobile', 'Mobile Number', 'tel', 'Contact Details', 2, true),
            $this->field('parent_email', 'Email Address', 'email', 'Contact Details', 2, true),
            $this->field('child_catholic_school', 'Attending Catholic School?', 'radio', 'School and Sacrament Details', 3, true, ['Yes', 'No']),
            $this->field('child_school', 'School Name', 'text', 'School and Sacrament Details', 3, false, [], 'school'),
            $this->field('child_daptism_place', 'Candidate was baptised in...', 'text', 'School and Sacrament Details', 3, false),
            $this->field('child_baptised_other', 'Other baptism details', 'text', 'School and Sacrament Details', 3, false),
            $this->field('child_baptism_date', 'Baptism Date', 'date', 'School and Sacrament Details', 3, false),
            $this->field('child_received_own_cert', 'Candidate received own certificate', 'checkbox', 'School and Sacrament Details', 3, false),
            $this->field('is_parental_commit', 'I confirm I am the parent/guardian and consent to this registration', 'checkbox', 'Parental Commitment', 4, true),
            $this->field('is_privacypolicy', 'I agree to the privacy policy', 'checkbox', 'Parental Commitment', 4, true),
            $this->field('signature', 'Parent/Guardian Signature', 'signature', 'Parental Commitment', 4, true),
        ];
    }

    private function buildEnniskerryConfirmationFields(): array
    {
        return [
            $this->field('child_firstname', "Candidate's First Name", 'text', 'Candidate Details', 1, true),
            $this->field('child_surname', "Candidate's Last Name", 'text', 'Candidate Details', 1, true),
            $this->field('child_dob', 'Date of Birth', 'date', 'Candidate Details', 1, true),
            $this->field('mother_firstname', "Mother's First Name", 'text', 'Candidate Details', 1, true),
            $this->field('mother_surname', "Mother's Surname", 'text', 'Candidate Details', 1, true),
            $this->field('parent_first_name', "Father's First Name", 'text', 'Candidate Details', 1, true),
            $this->field('parent_surname', "Father's Surname", 'text', 'Candidate Details', 1, true),
            $this->field('child_address1', 'Street Address', 'text', 'Contact Details', 2, true),
            $this->field('child_address2', 'Address Line 2', 'text', 'Contact Details', 2, false),
            $this->field('child_town', 'City', 'text', 'Contact Details', 2, true),
            $this->field('child_county', 'County', 'text', 'Contact Details', 2, true),
            $this->field('child_eircode', 'Eircode', 'text', 'Contact Details', 2, false),
            $this->field('child_country', 'Country', 'text', 'Contact Details', 2, false),
            $this->field('parent_mobile', 'Mobile Number', 'tel', 'Contact Details', 2, true),
            $this->field('parent_email', 'Email Address', 'email', 'Contact Details', 2, true),
            $this->field('child_catholic_school', 'Attending Catholic School?', 'radio', 'School and Baptismal Details', 3, true, ['Yes', 'No']),
            $this->field('child_school', 'School Name', 'text', 'School and Baptismal Details', 3, false, [], 'school'),
            $this->field('child_daptism_place', 'Candidate was baptised in...', 'text', 'School and Baptismal Details', 3, false),
            $this->field('child_baptised_other', 'Other baptism details', 'text', 'School and Baptismal Details', 3, false),
            $this->field('child_baptism_date', 'Baptism Date', 'date', 'School and Baptismal Details', 3, false),
            $this->field('is_penance_reconciliation', 'Has the candidate received the Sacrament of Penance/Reconciliation?', 'radio', 'Sacraments Received', 4, true, ['Yes', 'No']),
            $this->field('child_first_holy_communion', 'Has the candidate received First Holy Communion?', 'radio', 'Sacraments Received', 4, true, ['Yes', 'No']),
            $this->field('is_parental_commit', 'I confirm I am the parent/guardian and consent to this registration', 'checkbox', 'Parental Commitment', 5, true),
            $this->field('is_privacypolicy', 'I agree to the privacy policy', 'checkbox', 'Parental Commitment', 5, true),
            $this->field('signature', 'Parent/Guardian Signature', 'signature', 'Parental Commitment', 5, true),
        ];
    }

    private function buildStPetersFhcFields(): array
    {
        return [
            $this->field('child_firstname', "Child's First Name", 'text', 'Child Details', 1, true),
            $this->field('child_surname', "Child's Surname", 'text', 'Child Details', 1, true),
            $this->field('child_dob', "Child's Date of Birth", 'date', 'Child Details', 1, true),
            $this->field('school_year', 'Select First Communion Year', 'select', 'Child Details', 1, true, [], 'school_year'),
            $this->field('child_daptism_place', 'Name of the Church where your child was Baptised', 'text', 'Baptism & School', 2, true),
            $this->field('child_baptised_other', 'Other baptism details', 'text', 'Baptism & School', 2, false),
            $this->field('child_state_region', 'Baptism state/region', 'text', 'Baptism & School', 2, false),
            $this->field('baptism_church_email', 'Baptism church email', 'email', 'Baptism & School', 2, false),
            $this->field('child_baptism_date', 'Baptism Date', 'date', 'Baptism & School', 2, false),
            $this->field('child_school', 'School Name', 'select', 'Baptism & School', 2, true, [], 'school'),
            $this->field('child_teacher', "Your child's TEACHER", 'select', 'Baptism & School', 2, false, [], 'teacher'),
            $this->field('mother_firstname', "Mother's First Name", 'text', 'Parent and Contact Details', 3, true),
            $this->field('mother_surname', "Mother's Surname", 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_first_name', "Father's First Name", 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_surname', "Father's Surname", 'text', 'Parent and Contact Details', 3, true),
            $this->field('child_address1', 'Your Postal Address', 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_mobile', 'Your phone Number', 'tel', 'Parent and Contact Details', 3, true),
            $this->field('parent_email', 'Email Address', 'email', 'Parent and Contact Details', 3, true),
            $this->field('volunter_help', 'Would you like to be part of a planning group for Masses and the sacrament of First Holy Communion for your child?', 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('sacrament_conf_disfamily', 'Share contact details with parents\' group members?', 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('volunter_contribute', 'Voluntary Contribution', 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('is_privacypolicy', 'I agree that the parish may keep my contact details and contact me with church news and updates.', 'checkbox', 'Consent', 4, true),
            $this->field('signature', 'Parent/Guardian Signature', 'signature', 'Consent', 4, true),
        ];
    }

    private function buildStPetersConfirmationFields(): array
    {
        return [
            $this->field('child_firstname', "Your child's First Name", 'text', 'Child Details', 1, true),
            $this->field('child_surname', "Your child's Surname", 'text', 'Child Details', 1, true),
            $this->field('child_dob', "Your child's Date of Birth", 'date', 'Child Details', 1, true),
            $this->field('school_year', 'Confirmation year', 'select', 'Child Details', 1, true, [], 'school_year'),
            $this->field('child_daptism_place', 'Name the Church where your child was BAPTISED', 'text', 'Baptism & School', 2, true),
            $this->field('child_baptised_other', 'Other baptism details', 'text', 'Baptism & School', 2, false),
            $this->field('child_state_region', 'Baptism state/region', 'text', 'Baptism & School', 2, false),
            $this->field('baptism_church_email', 'Baptism church email', 'email', 'Baptism & School', 2, false),
            $this->field('child_baptism_date', 'Baptism Date', 'date', 'Baptism & School', 2, false),
            $this->field('child_school', 'School Name', 'select', 'Baptism & School', 2, true, [], 'school'),
            $this->field('child_teacher', "Who is your child's TEACHER", 'select', 'Baptism & School', 2, false, [], 'teacher'),
            $this->field('mother_firstname', "Mother's First Name", 'text', 'Parent and Contact Details', 3, true),
            $this->field('mother_surname', "Mother's Surname", 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_first_name', "Father's First Name", 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_surname', "Father's Surname", 'text', 'Parent and Contact Details', 3, true),
            $this->field('child_address1', 'Your Postal Address', 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_mobile', 'Your phone number', 'tel', 'Parent and Contact Details', 3, true),
            $this->field('parent_email', 'Your Email Address', 'email', 'Parent and Contact Details', 3, true),
            $this->field('volunter_help', 'Would you like to be part of a planning group for Masses and the sacrament of Confirmation for your child?', 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('sacrament_conf_disfamily', 'Share contact details with parents\' group members?', 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('volunter_contribute', 'Voluntary Contribution', 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('is_privacypolicy', 'I agree that the parish may keep my contact details and contact me with church news and updates.', 'checkbox', 'Consent', 4, true),
            $this->field('signature', 'Parent/Guardian Signature', 'signature', 'Consent', 4, true),
        ];
    }

    private function buildStFergalsFhcFields(): array
    {
        return [
            $this->field('child_firstname', "Your child's First name", 'text', 'Child Details', 1, true),
            $this->field('child_surname', "Your child's Surname", 'text', 'Child Details', 1, true),
            $this->field('child_dob', "Your child's Date of Birth", 'date', 'Child Details', 1, true),
            $this->field('school_year', 'Select the Year of First Communion', 'select', 'Child Details', 1, true, [], 'school_year'),
            $this->field('child_daptism_place', 'Name of the church where your child was baptised', 'text', 'Baptism & School', 2, true),
            $this->field('child_baptised_other', 'Other baptism details', 'text', 'Baptism & School', 2, false),
            $this->field('child_state_region', 'Baptism state/region', 'text', 'Baptism & School', 2, false),
            $this->field('baptism_church_email', 'Baptism church email', 'email', 'Baptism & School', 2, false),
            $this->field('child_baptism_date', 'Baptism Date', 'date', 'Baptism & School', 2, false),
            $this->field('child_school', 'School Name', 'select', 'Baptism & School', 2, true, [], 'school'),
            $this->field('child_teacher', "Name of your child's Teacher", 'select', 'Baptism & School', 2, false, [], 'teacher'),
            $this->field('mother_firstname', "Mother's First Name", 'text', 'Parent and Contact Details', 3, true),
            $this->field('mother_surname', "Mother's Surname", 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_first_name', "Father's First Name", 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_surname', "Father's Surname", 'text', 'Parent and Contact Details', 3, true),
            $this->field('child_address1', 'Your Postal Address', 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_mobile', 'Mobile/Phone number', 'tel', 'Parent and Contact Details', 3, true),
            $this->field('parent_email', 'Your email address', 'email', 'Parent and Contact Details', 3, true),
            $this->field('volunter_help', "Would you like to be part of a parents' group?", 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('sacramental_preparation', 'Willing to help with sacramental preparation?', 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('signature', 'Parent/Guardian Signature', 'signature', 'Consent', 4, true),
        ];
    }

    private function buildStFergalsConfirmationFields(): array
    {
        return [
            $this->field('child_firstname', "Your child's First Name", 'text', 'Child Details', 1, true),
            $this->field('child_surname', "Your child's Surname", 'text', 'Child Details', 1, true),
            $this->field('child_dob', "Your child's date of birth", 'date', 'Child Details', 1, true),
            $this->field('school_year', 'Select year of confirmation', 'select', 'Child Details', 1, true, [], 'school_year'),
            $this->field('child_daptism_place', 'Name of the church where your child was baptised', 'text', 'Baptism & School', 2, true),
            $this->field('child_baptised_other', 'Other baptism details', 'text', 'Baptism & School', 2, false),
            $this->field('child_state_region', 'Baptism state/region', 'text', 'Baptism & School', 2, false),
            $this->field('baptism_church_email', 'Baptism church email', 'email', 'Baptism & School', 2, false),
            $this->field('child_baptism_date', 'Baptism Date', 'date', 'Baptism & School', 2, false),
            $this->field('child_school', 'School Name', 'select', 'Baptism & School', 2, true, [], 'school'),
            $this->field('child_teacher', "Name of your child's Teacher", 'select', 'Baptism & School', 2, false, [], 'teacher'),
            $this->field('mother_firstname', "Mother's First Name", 'text', 'Parent and Contact Details', 3, true),
            $this->field('mother_surname', "Mother's Surname", 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_first_name', "Father's First Name", 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_surname', "Father's Surname", 'text', 'Parent and Contact Details', 3, true),
            $this->field('child_address1', 'Your Postal Address', 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_mobile', 'Mobile/Phone number', 'tel', 'Parent and Contact Details', 3, true),
            $this->field('parent_email', 'Your email address', 'email', 'Parent and Contact Details', 3, true),
            $this->field('volunter_help', "Would you like to be part of a parents' group?", 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('sacrament_conf_disfamily', 'Share contact details with parents\' group members?', 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('signature', 'Parent/Guardian Signature', 'signature', 'Consent', 4, true),
        ];
    }

    private function buildHolyRedeemerFhcFields(): array
    {
        return [
            $this->field('child_firstname', "Your child's first name", 'text', 'Child Details', 1, true),
            $this->field('child_surname', "Your child's Surname", 'text', 'Child Details', 1, true),
            $this->field('child_dob', "Your child's date of Birth", 'date', 'Child Details', 1, true),
            $this->field('school_year', 'State the Year of First Communion', 'select', 'Child Details', 1, true, [], 'school_year'),
            $this->field('child_daptism_place', 'Name of the church where your child was Baptised', 'text', 'Baptism & School', 2, true),
            $this->field('child_baptised_other', 'Other baptism details', 'text', 'Baptism & School', 2, false),
            $this->field('child_state_region', 'Baptism state/region', 'text', 'Baptism & School', 2, false),
            $this->field('baptism_church_email', 'Baptism church email', 'email', 'Baptism & School', 2, false),
            $this->field('child_baptism_date', 'Baptism Date', 'date', 'Baptism & School', 2, false),
            $this->field('child_school', 'School Name', 'select', 'Baptism & School', 2, true, [], 'school'),
            $this->field('child_teacher', "Teacher's Name", 'select', 'Baptism & School', 2, false, [], 'teacher'),
            $this->field('mother_firstname', "Mother's First Name", 'text', 'Parent and Contact Details', 3, true),
            $this->field('mother_surname', "Mother's Surname", 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_first_name', "Father's First Name", 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_surname', "Father's Surname", 'text', 'Parent and Contact Details', 3, true),
            $this->field('child_address1', 'Postal Address of your residence', 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_mobile', 'Mobile/Phone number', 'tel', 'Parent and Contact Details', 3, true),
            $this->field('parent_email', 'Your email address', 'email', 'Parent and Contact Details', 3, true),
            $this->field('volunter_help', "Would you like to be part of a parents' group?", 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('sacrament_conf_disfamily', 'Share contact details with parents\' group members?', 'radio', 'Consent', 4, true, ['Yes', 'No']),
            $this->field('signature', 'Parent/Guardian Signature', 'signature', 'Consent', 4, true),
        ];
    }

    private function buildHolyRedeemerConfirmationFields(): array
    {
        return [
            $this->field('child_firstname', "Your child's First Name", 'text', 'Child Details', 1, true),
            $this->field('child_surname', "Your child's Surname", 'text', 'Child Details', 1, true),
            $this->field('child_dob', "Your child's date of Birth", 'date', 'Child Details', 1, true),
            $this->field('school_year', 'Year of Confirmation', 'select', 'Child Details', 1, true, [], 'school_year'),
            $this->field('child_daptism_place', 'Name of the Church where your child was Baptised', 'text', 'Baptism & School', 2, true),
            $this->field('child_baptised_other', 'Other baptism details', 'text', 'Baptism & School', 2, false),
            $this->field('child_state_region', 'Baptism state/region', 'text', 'Baptism & School', 2, false),
            $this->field('baptism_church_email', 'Baptism church email', 'email', 'Baptism & School', 2, false),
            $this->field('child_baptism_date', 'Baptism Date', 'date', 'Baptism & School', 2, false),
            $this->field('child_school', 'School Name', 'select', 'Baptism & School', 2, true, [], 'school'),
            $this->field('child_teacher', "Teacher's Name", 'select', 'Baptism & School', 2, false, [], 'teacher'),
            $this->field('mother_firstname', "Mother's First Name", 'text', 'Parent and Contact Details', 3, true),
            $this->field('mother_surname', "Mother's Surname", 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_first_name', "Father's First Name", 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_surname', "Father's Surname", 'text', 'Parent and Contact Details', 3, true),
            $this->field('child_address1', 'Your Postal Address', 'text', 'Parent and Contact Details', 3, true),
            $this->field('parent_mobile', 'Mobile/Phone number', 'tel', 'Parent and Contact Details', 3, true),
            $this->field('parent_email', 'Your email address', 'email', 'Parent and Contact Details', 3, true),
            $this->field('volunter_help', "Would you like to be part of a parents' group?", 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('sacrament_conf_disfamily', 'Share contact details with parents\' group members?', 'radio', 'Consent', 4, false, ['Yes', 'No']),
            $this->field('signature', 'Parent/Guardian Signature', 'signature', 'Consent', 4, true),
        ];
    }
}

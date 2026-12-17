<?php

namespace App\Models\Settings;

use App\Traits\UsesTenantDb;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChurchFormConfig extends Model
{
    use HasFactory, SoftDeletes, UsesTenantDb;

    protected $table = 'church_form_configs';

    protected $fillable = [
        'churches_id',
        'sacrament',
        'status',
        'address_format',
        'show_home_school_toggle',
        'show_teacher_field',
        'school_widget_type',
        'father_name_required',
        'mobile_maxlength',
        'show_baptised_catholic_field',
        'baptism_other_variant',
        'force_baptism_other_option',
        'show_parental_commitment',
        'show_privacy_policy',
        'privacy_policy_text',
        'show_volunteer_help',
        'volunteer_help_label',
        'volunteer_help_hint',
        'sacrament_conf_disfamily_mode',
        'show_sacramental_preparation',
        'show_volunteer_contribute',
        'show_payment_choice',
        'show_penance_reconciliation',
        'show_received_fhc',
        'step_layout',
        'field_labels',
        'created_user_id',
        'updated_user_id',
        'deleted_user_id',
    ];

    protected $casts = [
        'show_home_school_toggle' => 'boolean',
        'show_teacher_field' => 'boolean',
        'father_name_required' => 'boolean',
        'show_baptised_catholic_field' => 'boolean',
        'force_baptism_other_option' => 'boolean',
        'show_parental_commitment' => 'boolean',
        'show_privacy_policy' => 'boolean',
        'show_volunteer_help' => 'boolean',
        'show_sacramental_preparation' => 'boolean',
        'show_volunteer_contribute' => 'boolean',
        'show_payment_choice' => 'boolean',
        'show_penance_reconciliation' => 'boolean',
        'show_received_fhc' => 'boolean',
        'step_layout' => 'array',
        'field_labels' => 'array',
    ];

    /**
     * Find config by sacrament type and optionally by churches_id.
     */
    public static function findBySacrament(string $sacrament, ?int $churchId = null): ?self
    {
        $query = self::where('sacrament', $sacrament)
            ->where('status', 'active');

        if ($churchId) {
            $query->where('churches_id', $churchId);
        }

        return $query->first();
    }

    /**
     * Return default config for churches without explicit config.
     */
    public static function defaults(string $sacrament): array
    {
        return [
            'address_format' => 'single_line',
            'show_home_school_toggle' => false,
            'show_teacher_field' => false,
            'school_widget_type' => 'dropdown',
            'father_name_required' => true,
            'mobile_maxlength' => 12,
            'show_baptised_catholic_field' => false,
            'baptism_other_variant' => 'full',
            'force_baptism_other_option' => false,
            'show_parental_commitment' => false,
            'show_privacy_policy' => false,
            'privacy_policy_text' => null,
            'show_volunteer_help' => false,
            'volunteer_help_label' => null,
            'volunteer_help_hint' => null,
            'sacrament_conf_disfamily_mode' => 'hidden',
            'show_sacramental_preparation' => false,
            'show_volunteer_contribute' => false,
            'show_payment_choice' => false,
            'show_penance_reconciliation' => false,
            'show_received_fhc' => false,
            'step_layout' => null,
            'field_labels' => null,
        ];
    }
}

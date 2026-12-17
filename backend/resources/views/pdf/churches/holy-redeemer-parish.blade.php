<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Holy Redeemer Parish - Registration Form PDF</title>
    <style>
        @page {
            margin: 25px 35px 25px 35px;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            color: #111111;
            line-height: 1.3;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }

        .logo-cell {
            text-align: left;
            vertical-align: middle;
            padding: 0 0 5px 0;
        }

        .parish-header-box {
            text-align: center;
            margin-bottom: 8px;
        }

        .parish-name {
            font-size: 18px;
            font-weight: bold;
            color: #1a2e40;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .main-title-box {
            background-color: #e2e2e2;
            border: 1px solid #000000;
            text-align: center;
            font-weight: bold;
            font-size: 14px;
            padding: 7px 10px;
            margin-bottom: 10px;
        }

        .section-header {
            background-color: #e2e2e2;
            border: 1px solid #000000;
            border-bottom: none;
            font-weight: bold;
            font-size: 11px;
            padding: 5px 10px;
            margin-top: 8px;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #000000;
            margin-bottom: 8px;
        }

        .data-table tr {
            border-bottom: 1px solid #000000;
        }

        .data-table tr:last-child {
            border-bottom: none;
        }

        .data-table td {
            padding: 4px 8px;
            vertical-align: middle;
        }

        .label-col {
            width: 42%;
            text-align: right;
            font-weight: bold;
            border-right: 1px solid #000000;
            background-color: #ffffff;
        }

        .value-col {
            width: 58%;
            text-align: left;
            background-color: #ffffff;
        }

        .full-text-cell {
            padding: 6px 10px;
            font-size: 11px;
        }

        .signature-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #000000;
        }

        .signature-table td {
            padding: 6px 10px;
            vertical-align: middle;
        }

        .sig-label {
            width: 30%;
            font-weight: bold;
            font-size: 11px;
        }

        .sig-img-cell {
            width: 45%;
            text-align: left;
        }

        .sig-img {
            max-height: 45px;
            max-width: 200px;
            object-fit: contain;
        }

        .sig-date {
            width: 25%;
            text-align: right;
            font-weight: bold;
            font-size: 11px;
        }

        .checkmark {
            font-family: DejaVu Sans, sans-serif;
            font-weight: bold;
        }
    </style>
</head>

<body>

    <!-- Header Logo Banner -->
    <table class="header-table">
        <tr>
            <td class="logo-cell">
                @php
                    $logoCandidates = [
                        $logo_base64 ?? null,
                        storage_path('app/public/logo1.png'),
                        storage_path('app/public/logo1.jpg'),
                        storage_path('app/public/logo.png'),
                        storage_path('app/public/logo.jpg'),
                        dirname(base_path()) . '/church-frontend/public/logo1.png',
                        dirname(base_path()) . '/church-frontend/public/logo.png',
                        public_path('logo1.png'),
                        public_path('logo.png'),
                    ];

                    $logoSrc = null;
                    foreach ($logoCandidates as $candidate) {
                        if (empty($candidate))
                            continue;
                        if (is_string($candidate) && str_starts_with($candidate, 'data:image/')) {
                            $logoSrc = $candidate;
                            break;
                        }
                        if (is_string($candidate) && is_file($candidate)) {
                            $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
                            $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'svg' => 'image/svg+xml'];
                            $mime = $mimeMap[$ext] ?? 'image/png';
                            $logoSrc = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($candidate));
                            break;
                        }
                    }
                @endphp
                @if($logoSrc)
                    <img src="{{ $logoSrc }}"
                        style="display:block; width: 180px; height: 60px; object-fit: contain; margin: 0;"
                        alt="Church logo" />
                @endif
            </td>
        </tr>
    </table>

    <!-- Parish Header -->
    <!--
    <div class="parish-header-box">
        <div class="parish-name">Holy Redeemer Parish</div>
    </div>
    -->

    <!-- Title Box -->
    <div class="main-title-box">
        {{ $sacrament_type ?? 'First Holy Communion' }} Registration Form
    </div>

    <!-- Candidate Details -->
    <div class="section-header">Candidate Details</div>
    <table class="data-table">
        <tr>
            <td class="label-col">Candidate's First Name:</td>
            <td class="value-col">{{ $child_data['candidate_first_name'] ?? $child_data['child_firstname'] ?? '' }}</td>
        </tr>
        <tr>
            <td class="label-col">Candidate's Last Name:</td>
            <td class="value-col">
                {{ $child_data['candidate_last_name'] ?? $child_data['candidate_surname'] ?? $child_data['child_surname'] ?? '' }}
            </td>
        </tr>
        <tr>
            <td class="label-col">Date of Birth:</td>
            <td class="value-col">{{ $child_data['date_of_birth'] ?? $child_data['child_dob'] ?? '' }}</td>
        </tr>
        <tr>
            <td class="label-col">Mother's First Name:</td>
            <td class="value-col">{{ $child_data['mother_first_name'] ?? $child_data['mother_firstname'] ?? '' }}</td>
        </tr>
        <tr>
            <td class="label-col">Mother's Last Name:</td>
            <td class="value-col">{{ $child_data['mother_last_name'] ?? $child_data['mother_surname'] ?? '' }}</td>
        </tr>
        <tr>
            <td class="label-col">Father's First Name:</td>
            <td class="value-col">{{ $child_data['father_first_name'] ?? $child_data['father_firstname'] ?? '' }}</td>
        </tr>
        <tr>
            <td class="label-col">Father's Last Name:</td>
            <td class="value-col">{{ $child_data['father_last_name'] ?? $child_data['father_surname'] ?? '' }}</td>
        </tr>
    </table>

    <!-- Contact Details -->
    <div class="section-header">Contact Details</div>
    <table class="data-table">
        <tr>
            <td class="label-col">Postal / Street Address:</td>
            <td class="value-col">
                {{ $child_data['street_address'] ?? $child_data['child_address1'] ?? $child_data['child_address'] ?? '' }}
            </td>
        </tr>
        @if(!empty($child_data['address_line_2']) || !empty($child_data['child_address2']))
            <tr>
                <td class="label-col">Address Line 2:</td>
                <td class="value-col">{{ $child_data['address_line_2'] ?? $child_data['child_address2'] ?? '' }}</td>
            </tr>
        @endif
        @if(!empty($child_data['city']) || !empty($child_data['child_town']))
            <tr>
                <td class="label-col">City / Town:</td>
                <td class="value-col">{{ $child_data['city'] ?? $child_data['child_town'] ?? '' }}</td>
            </tr>
        @endif
        <tr>
            <td class="label-col">County:</td>
            <td class="value-col">{{ $child_data['county'] ?? $child_data['child_county'] ?? '' }}</td>
        </tr>
        <tr>
            <td class="label-col">Eircode:</td>
            <td class="value-col">{{ $child_data['eircode'] ?? $child_data['child_eircode'] ?? '' }}</td>
        </tr>
        <tr>
            <td class="label-col">Country:</td>
            <td class="value-col">{{ $child_data['country'] ?? $child_data['child_country'] ?? 'Ireland' }}</td>
        </tr>
        <tr>
            <td class="label-col">Mobile Number:</td>
            <td class="value-col">
                {{ $child_data['mobile_number'] ?? $child_data['mobile'] ?? $child_data['parent_mobile'] ?? '' }}
            </td>
        </tr>
        <tr>
            <td class="label-col">Email Address:</td>
            <td class="value-col">
                {{ $child_data['email_address'] ?? $child_data['email'] ?? $child_data['parent_email'] ?? '' }}
            </td>
        </tr>
    </table>

    <!-- School and Teacher Details -->
    <div class="section-header">School and Teacher Details</div>
    <table class="data-table">
        <tr>
            <td class="label-col">Is your child home schooled?:</td>
            <td class="value-col">{{ $child_data['home_schooled'] ?? 'No' }}</td>
        </tr>
        <tr>
            <td class="label-col">Child's School:</td>
            <td class="value-col">
                {{ $child_data['child_school'] ?? $child_data['school_name'] ?? $child_data['school'] ?? '' }}
            </td>
        </tr>
        @if(!empty($child_data['child_teacher']) || !empty($child_data['teacher_name']) || !empty($child_data['teacher_name_other']))
            <tr>
                <td class="label-col">Teacher Name:</td>
                <td class="value-col">
                    {{ $child_data['child_teacher'] ?? $child_data['teacher_name'] ?? $child_data['teacher_name_other'] ?? '' }}
                </td>
            </tr>
        @endif
    </table>

    <!-- Sacrament and Baptismal Details -->
    <div class="section-header">Sacrament and Baptismal Details</div>
    <table class="data-table">
        <tr>
            <td class="label-col">Candidate baptised Catholic?:</td>
            <td class="value-col">
                {{ $child_data['baptised_catholic'] ?? $child_data['child_catholic_school'] ?? 'Yes' }}
            </td>
        </tr>
        <tr>
            <td class="label-col">Candidate was baptised in:</td>
            <td class="value-col">
                {{ $child_data['child_daptism_place'] ?? $child_data['baptised_parish'] ?? $child_data['church_baptised'] ?? $child_data['child_baptised_other'] ?? '' }}
            </td>
        </tr>
        @if(!empty($child_data['church_baptised_address']))
            <tr>
                <td class="label-col">Address of Church Baptised:</td>
                <td class="value-col">{{ $child_data['church_baptised_address'] }}</td>
            </tr>
        @endif
        @if(!empty($child_data['church_baptised_email']) || !empty($child_data['baptism_church_email']))
            <tr>
                <td class="label-col">Email of Church Baptised:</td>
                <td class="value-col">{{ $child_data['church_baptised_email'] ?? $child_data['baptism_church_email'] }}</td>
            </tr>
        @endif
        <tr>
            <td class="label-col">Date of Baptism:</td>
            <td class="value-col">
                {{ $child_data['baptism_date'] ?? $child_data['child_baptism_date'] ?? $child_data['child_daptism_date'] ?? '' }}
            </td>
        </tr>
        @if(!empty($child_data['is_penance_reconciliation']))
            <tr>
                <td class="label-col">Received Sacrament of Penance/Reconciliation?:</td>
                <td class="value-col">{{ $child_data['is_penance_reconciliation'] }}</td>
            </tr>
        @endif
        @if(!empty($child_data['child_first_holy_communion']))
            <tr>
                <td class="label-col">Received Sacrament of Holy Communion?:</td>
                <td class="value-col">{{ $child_data['child_first_holy_communion'] }}</td>
            </tr>
        @endif
    </table>

    <!-- Parish Group & Voluntary Contribution -->
    @if(!empty($child_data['volunter_help']) || !empty($child_data['sacrament_conf_disfamily']) || !empty($child_data['sacramental_preparation']) || !empty($child_data['volunter_contribute']) || !empty($child_data['payment_choice']))
        <div class="section-header">Parish Group & Voluntary Contribution</div>
        <table class="data-table">
            @if(!empty($child_data['volunter_help']))
                <tr>
                    <td class="label-col">Part of Parents' Planning Group?:</td>
                    <td class="value-col">{{ $child_data['volunter_help'] }}</td>
                </tr>
            @endif
            @if(!empty($child_data['sacrament_conf_disfamily']))
                <tr>
                    <td class="label-col">Share contact details with planning group?:</td>
                    <td class="value-col">{{ $child_data['sacrament_conf_disfamily'] }}</td>
                </tr>
            @endif
            @if(!empty($child_data['sacramental_preparation']))
                <tr>
                    <td class="label-col">Consent to preparation program at Parish Centre?:</td>
                    <td class="value-col">{{ $child_data['sacramental_preparation'] }}</td>
                </tr>
            @endif
            @if(!empty($child_data['volunter_contribute']) || !empty($child_data['payment_choice']))
                <tr>
                    <td class="label-col">Voluntary Contribution Option:</td>
                    <td class="value-col">{{ $child_data['payment_choice'] ?? $child_data['volunter_contribute'] }}</td>
                </tr>
            @endif
        </table>
    @endif

    <!-- Parental Commitment -->
    <div class="section-header">Parental Commitment</div>
    <table class="data-table">
        <tr>
            <td class="full-text-cell">
                <span class="checkmark">&#10003;</span> I/We will give my/our child full support in preparation for
                {{ $sacrament_type ?? 'First Holy Communion' }}.
            </td>
        </tr>
    </table>

    <!-- Holy Redeemer Parish (GDPR) Privacy Policy -->
    <div class="section-header">Holy Redeemer Parish (GDPR) Privacy Policy</div>
    <table class="data-table">
        <tr>
            <td class="full-text-cell">
                <span class="checkmark">&#10003;</span> Tick the box to confirm you are happy for Holy Redeemer Parish
                to
                hold your information in the Parish database.
            </td>
        </tr>
    </table>

    <!-- Declaration / Signature -->
    <div class="section-header">Declaration / Signature</div>
    <table class="signature-table">
        <tr>
            <td class="sig-label">Signature</td>
            <td class="sig-img-cell">
                @php
                    $sig = $child_data['parent_signature'] ?? $child_data['signature_data'] ?? $child_data['signature'] ?? null;
                    if ($sig && str_contains($sig, 'image/png') && !function_exists('imagecreatefrompng')) {
                        $sig = str_replace('data:image/png', 'data:image/jpeg', $sig);
                    }
                @endphp
                @if($sig)
                    <img src="{{ $sig }}" class="sig-img" alt="Signature" />
                @endif
            </td>
            <td class="sig-date">
                {{ $submitted_date ?? date('d/m/Y') }}
            </td>
        </tr>
    </table>

</body>

</html>
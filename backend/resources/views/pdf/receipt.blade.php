<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt</title>
    <style>
        @page {
            margin: 0px;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 14px;
            color: #333333;
            line-height: 1.6;
            margin: 0;
            padding: 0;
            background-color: #ffffff;
        }
        .container {
            padding: 50px;
        }
        .header {
            width: 100%;
            border-bottom: 2px solid #eaeaea;
            padding-bottom: 20px;
            margin-bottom: 40px;
        }
        .header table {
            width: 100%;
            border-collapse: collapse;
        }
        .logo-img {
            max-height: 80px;
            max-width: 250px;
            object-fit: contain;
        }
        .fallback-org-name {
            font-size: 24px;
            font-weight: bold;
            color: #2c3e50;
            line-height: 1.2;
        }
        .receipt-title {
            font-size: 32px;
            font-weight: bold;
            color: #2c3e50;
            text-align: right;
            text-transform: uppercase;
            letter-spacing: 2px;
        }
        .meta-info {
            width: 100%;
            margin-bottom: 40px;
        }
        .meta-info table {
            width: 100%;
            border-collapse: collapse;
        }
        .meta-info td {
            vertical-align: top;
        }
        .bill-to {
            width: 50%;
        }
        .bill-to h3 {
            font-size: 14px;
            color: #7f8c8d;
            text-transform: uppercase;
            margin-bottom: 8px;
            font-weight: 600;
        }
        .bill-to p {
            font-size: 16px;
            font-weight: bold;
            color: #2c3e50;
            margin: 0;
        }
        .receipt-details {
            width: 50%;
            text-align: right;
        }
        .receipt-details table {
            width: auto;
            float: right;
        }
        .receipt-details th {
            text-align: right;
            padding-right: 15px;
            color: #7f8c8d;
            font-weight: 600;
            font-size: 14px;
        }
        .receipt-details td {
            text-align: right;
            font-weight: bold;
            color: #2c3e50;
            font-size: 14px;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 40px;
        }
        .items-table th {
            background-color: #f8f9fa;
            color: #2c3e50;
            font-weight: bold;
            text-align: left;
            padding: 12px 15px;
            border-top: 1px solid #eaeaea;
            border-bottom: 2px solid #eaeaea;
            text-transform: uppercase;
            font-size: 12px;
        }
        .items-table th.col-amount {
            text-align: right;
        }
        .items-table td {
            padding: 15px;
            border-bottom: 1px solid #eaeaea;
            color: #333;
            font-size: 14px;
        }
        .items-table td.col-amount {
            text-align: right;
            font-weight: bold;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
        }
        .summary-table td {
            padding: 10px 15px;
            text-align: right;
        }
        .summary-label {
            color: #7f8c8d;
            font-weight: 600;
            font-size: 14px;
        }
        .summary-value {
            font-weight: bold;
            color: #2c3e50;
            font-size: 18px;
            width: 150px;
        }
        .summary-total .summary-label,
        .summary-total .summary-value {
            color: #2c3e50;
            font-size: 20px;
            border-top: 2px solid #eaeaea;
            padding-top: 15px;
        }
        .footer {
            margin-top: 60px;
            text-align: center;
            color: #7f8c8d;
            font-size: 12px;
            border-top: 1px solid #eaeaea;
            padding-top: 20px;
        }
        .banner {
            background-color: #e8f4f8;
            color: #2980b9;
            padding: 10px;
            text-align: center;
            font-weight: bold;
            border-radius: 4px;
            margin-bottom: 30px;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <table>
                <tr>
                    <td style="width: 50%;">
                        @if(!empty($logoSrc))
                            <img src="{{ $logoSrc }}" class="logo-img" alt="Logo" />
                        @else
                            <div class="fallback-org-name">{!! nl2br(e($churchName)) !!}</div>
                        @endif
                    </td>
                    <td style="width: 50%;" class="receipt-title">
                        Receipt
                    </td>
                </tr>
            </table>
        </div>

        <div class="banner">
            Receipt for Voluntary Contribution
        </div>

        <!-- Meta Info -->
        <div class="meta-info">
            <table>
                <tr>
                    <td class="bill-to">
                        <h3>Received From</h3>
                        <p>{{ $childName }}</p>
                    </td>
                    <td class="receipt-details">
                        <table>
                            <tr>
                                <th>Receipt No:</th>
                                <td>#{{ $receiptId }}</td>
                            </tr>
                            <tr>
                                <th>Date:</th>
                                <td>{{ $receiptDate }}</td>
                            </tr>
                            @if(!empty($charityNumber))
                            <tr>
                                <th>Charity No:</th>
                                <td>{{ $charityNumber }}</td>
                            </tr>
                            @endif
                        </table>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Line Items -->
        <table class="items-table">
            <thead>
                <tr>
                    <th class="col-desc">Description</th>
                    <th class="col-amount">Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="col-desc">Contribution</td>
                    <td class="col-amount">&euro; {{ number_format((float)$baseAmount, 2) }}</td>
                </tr>
                @if((float)$serviceCharge > 0)
                <tr>
                    <td class="col-desc">Service Charges</td>
                    <td class="col-amount">&euro; {{ number_format((float)$serviceCharge, 2) }}</td>
                </tr>
                @endif
            </tbody>
        </table>

        <!-- Summary -->
        <table class="summary-table">
            <tr class="summary-total">
                <td class="summary-label">Total Amount:</td>
                <td class="summary-value">&euro; {{ number_format((float)$baseAmount + (float)$serviceCharge, 2) }}</td>
            </tr>
        </table>

        <!-- Footer -->
        <div class="footer">
            Thank you for your generous contribution.<br>
            {{ $churchName }}
        </div>
    </div>
</body>
</html>
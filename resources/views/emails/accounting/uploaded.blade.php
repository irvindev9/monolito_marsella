@extends('emails.layout')

@section('title', 'Estado de cuenta pendiente de aprobación')
@section('header_badge', 'Contabilidad · ' . $statement->period)

@section('content')
    @php
        $periodLabel = $statement->periodLabel();
        $movementsCount = $statement->movements_count ?? $statement->movements()->count();
    @endphp

    <h2 style="margin:0 0 8px;font-size:17px;font-weight:700;color:#1c2633;">
        Estado de cuenta pendiente de aprobación
    </h2>
    <p style="margin:0 0 18px;font-size:14px;line-height:1.5;color:#4b5563;">
        El estado de cuenta preliminar de {{ $periodLabel }} ya se ha subido y está en espera de aprobación por un administrador para su publicación.
    </p>

    <div style="margin:0 0 18px;padding:16px 18px;background:#e4ebf2;border-left:4px solid #2A4B6D;border-radius:6px;">
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#2A4B6D;margin-bottom:4px;">
            Periodo
        </div>
        <div style="font-size:20px;font-weight:700;color:#1c2633;text-transform:capitalize;">
            {{ $periodLabel }}
        </div>
    </div>

    <table width="100%" cellpadding="9" cellspacing="0" style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;font-size:14px;margin-bottom:22px;">
        <tr>
            <td style="color:#6b7280;width:170px;border-bottom:1px solid #eceef1;">Movimientos registrados</td>
            <td style="font-weight:700;border-bottom:1px solid #eceef1;">{{ $movementsCount }}</td>
        </tr>
        <tr>
            <td style="color:#6b7280;border-bottom:1px solid #eceef1;">Saldo inicial</td>
            <td style="font-weight:700;border-bottom:1px solid #eceef1;">${{ number_format((float) $statement->initial_balance, 2) }} MXN</td>
        </tr>
        <tr>
            <td style="color:#6b7280;border-bottom:1px solid #eceef1;">Ingresos</td>
            <td style="font-weight:700;color:#047857;border-bottom:1px solid #eceef1;">+${{ number_format((float) $statement->total_income, 2) }} MXN</td>
        </tr>
        <tr>
            <td style="color:#6b7280;border-bottom:1px solid #eceef1;">Egresos</td>
            <td style="font-weight:700;color:#be123c;border-bottom:1px solid #eceef1;">-${{ number_format((float) $statement->total_expense, 2) }} MXN</td>
        </tr>
        <tr>
            <td style="color:#6b7280;">Saldo final</td>
            <td style="font-weight:700;">${{ number_format((float) $statement->final_balance, 2) }} MXN</td>
        </tr>
    </table>

    <a href="{{ url('/admin') }}"
       style="display:inline-block;padding:10px 18px;background:#2A4B6D;color:#ffffff;text-decoration:none;border-radius:6px;font-size:14px;font-weight:700;">
        Revisar y aprobar en Administración
    </a>
@endsection

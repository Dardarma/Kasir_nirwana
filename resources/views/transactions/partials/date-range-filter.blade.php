@use('Carbon\Carbon')
@php
    $tanggalDari = request('tanggal_dari');
    $tanggalSampai = request('tanggal_sampai');
    $formatTanggalFilter = static function (?string $value): ?string {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::parse($value)->format('d/m/Y');
        } catch (Throwable) {
            return $value;
        }
    };
    $labelDari = $formatTanggalFilter($tanggalDari);
    $labelSampai = $formatTanggalFilter($tanggalSampai);
    $dateRangeLabel = match (true) {
        $labelDari && $labelSampai => $labelDari . ' - ' . $labelSampai,
        (bool) $labelDari => $labelDari . ' - ...',
        (bool) $labelSampai => '... - ' . $labelSampai,
        default => '',
    };
@endphp

<div class="input-group input-group-sm mx-1 date-range-filter-group" style="width: 235px;">
    <div class="input-group-prepend">
        <span class="input-group-text"><i class="far fa-calendar-alt"></i></span>
    </div>
    <input type="text"
        class="form-control js-date-range-filter"
        value="{{ $dateRangeLabel }}"
        placeholder="Rentang tanggal"
        autocomplete="off"
        readonly
        style="background-color: #fff; cursor: pointer;">
    @if ($tanggalDari || $tanggalSampai)
        <div class="input-group-append">
            <button type="button" class="btn btn-default js-date-range-clear" title="Reset tanggal" aria-label="Reset tanggal">
                <i class="fas fa-times"></i>
            </button>
        </div>
    @endif
    <input type="hidden" name="tanggal_dari" value="{{ $tanggalDari }}">
    <input type="hidden" name="tanggal_sampai" value="{{ $tanggalSampai }}">
</div>

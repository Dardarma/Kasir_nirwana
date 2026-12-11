@extends('layouts.app')

@section('styles')
<style>
    .revision-page { padding-top: .5rem; padding-bottom: 1.5rem; }
    .revision-page .card-header { padding: 1rem 1.25rem; }
    .revision-page .card-title { float: none; margin: 0; line-height: 1.5; overflow-wrap: anywhere; }
    .revision-page .revision-notice { margin-bottom: 1.5rem; line-height: 1.6; }
    .revision-page .revision-fields { margin-bottom: .75rem; }
    .revision-page .revision-items-section { margin-bottom: 1.5rem; }
    .revision-page .revision-items-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: .75rem; }
    .revision-page .revision-items-header h4 { font-size: 1rem; font-weight: 600; margin: 0; }
    .revision-page .revision-items-header .btn { flex-shrink: 0; }
    .revision-page .table-responsive > .revision-table { table-layout: fixed; min-width: 940px !important; margin-bottom: 0; }
    .revision-page .table-responsive > .revision-table-production { min-width: 660px !important; }
    .revision-table .col-quantity { width: 120px; }
    .revision-table .col-unit { width: 140px; }
    .revision-table .col-price { width: 160px; }
    .revision-table .col-subtotal { width: 150px; }
    .revision-table .col-action { width: 125px; }
    .revision-page .revision-table th { background: #f8fafc; border-bottom-width: 1px; font-size: .875rem; }
    .revision-page .revision-table th, .revision-page .revision-table td { padding: .85rem .75rem; vertical-align: middle; }
    .revision-page .revision-table .form-control { width: 100%; min-width: 0; }
    .revision-page .revision-table td:nth-child(2) input,
    .revision-page .revision-table [data-price] { text-align: right; }
    .revision-page .revision-table td:nth-child(3) { overflow-wrap: anywhere; white-space: normal; }
    .revision-page .revision-table [data-subtotal] { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .revision-page .revision-table .btn { white-space: nowrap; }
    .revision-page .revision-payment { max-width: 480px; margin: 0 0 1.5rem auto; padding: 1.25rem; border: 1px solid #dee2e6; border-radius: .375rem; background: #f8fafc; }
    .revision-page .revision-total { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline; gap: .5rem 1rem; margin-bottom: 1rem; padding-bottom: 1rem; border-bottom: 1px solid #dee2e6; }
    .revision-page .revision-total strong { font-size: 1.25rem; overflow-wrap: anywhere; }
    .revision-page .revision-payment .form-group { margin-bottom: 0; }
    .revision-page .revision-payment .form-text { margin-top: .5rem; line-height: 1.5; }
    .revision-page .revision-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .75rem; padding-top: 1.25rem; border-top: 1px solid #dee2e6; }
    .revision-page #edit-errors { white-space: pre-line; }
    @media (max-width: 575.98px) {
        .revision-page .card-body { padding: 1rem; }
        .revision-page .revision-payment { max-width: none; padding: 1rem; }
        .revision-page .revision-actions .btn { flex: 1 1 140px; min-height: 44px; }
    }
</style>
@endsection

@section('content')
@php($hasPayment = in_array($module, ['kasir', 'pembelian']))
<div class="container-fluid revision-page">
    <div class="card">
        <div class="card-header"><h3 class="card-title">Edit {{ $module === 'kasir' ? 'Penjualan' : ucfirst($module) }} — {{ $transaksi->kode_transaksi }}</h3></div>
        <div class="card-body">
            <div id="edit-errors" class="alert alert-danger" role="alert" hidden></div>
            <p class="text-muted revision-notice">Setelah disimpan, transaksi mendapatkan nomor baru. Riwayat nomor sebelumnya tetap tersimpan.</p>
            @if ($transaksi->transaksiSebelumnya)
                <details class="mb-3">
                    <summary>Riwayat sebelum perubahan terakhir: {{ $transaksi->transaksiSebelumnya->kode_transaksi }}</summary>
                    <p>Diubah oleh {{ $transaksi->pengubah?->name ?? '-' }} pada {{ $transaksi->created_at }}.</p>
                    <ul>
                        @foreach ($transaksi->transaksiSebelumnya->transaksiDetail as $previousItem)
                            <li>{{ $previousItem->nama_barang }}: {{ format_jumlah($previousItem->jumlah) }} {{ $previousItem->satuan }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
            <form id="revision-form" method="POST" action="{{ route($module.'.revision', $transaksi->id, false) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="version" value="{{ $transaksi->revisionToken() }}">
                <div class="form-row revision-fields">
                    <div class="form-group col-md-4"><label for="tanggal">Tanggal</label><input class="form-control" type="date" id="tanggal" name="tanggal" value="{{ $transaksi->tanggal }}" required></div>
                    @if ($module === 'kasir')
                    <div class="form-group col-md-4"><label for="customer_id">Customer</label><select class="form-control" name="customer_id" id="customer_id" required>
                        @foreach ($customers as $customer)<option value="{{ $customer->id }}" @selected($customer->id === $transaksi->customer_id)>{{ $customer->name }}</option>@endforeach
                    </select></div>
                    @endif
                    @if ($hasPayment)
                    <div class="form-group col-md-4"><label for="metode_pembayaran">Metode pembayaran</label><select class="form-control" name="metode_pembayaran" id="metode_pembayaran" required>
                        @foreach (['tunai', 'transfer', 'qris'] as $method)<option @selected($method === $transaksi->metode_pembayaran) value="{{ $method }}">{{ strtoupper($method) }}</option>@endforeach
                    </select></div>
                    @endif
                </div>
                <section class="revision-items-section" aria-labelledby="revision-items-title">
                <div class="revision-items-header">
                    <h4 id="revision-items-title">Item Transaksi</h4>
                    <button type="button" class="btn btn-outline-primary" id="add-item">Tambah Item</button>
                </div>
                <div class="table-responsive"><table class="table table-bordered revision-table {{ $module === 'produksi' ? 'revision-table-production' : '' }}">
                    <colgroup>
                        <col><col class="col-quantity"><col class="col-unit">
                        @if ($hasPayment)<col class="col-price"><col class="col-subtotal">@endif
                        <col class="col-action">
                    </colgroup>
                    <thead><tr><th scope="col">Barang</th><th scope="col">Jumlah</th><th scope="col">Satuan</th>@if ($hasPayment)<th scope="col">Harga satuan</th><th scope="col" class="text-right">Subtotal</th>@endif<th scope="col">Aksi</th></tr></thead>
                    <tbody id="revision-items"></tbody>
                </table></div>
                </section>
                @if ($hasPayment)
                <div class="revision-payment">
                <div class="revision-total"><span>Total transaksi</span><strong id="revision-total" aria-live="polite"></strong></div>
                <div class="form-group"><label for="customer_bayar">Jumlah dibayar</label><input class="form-control" id="customer_bayar" name="customer_bayar" type="number" min="0" step="1" value="{{ $transaksi->customer_bayar }}" required><small class="form-text text-muted">Jika total berubah, periksa jumlah dibayar dan selisih pembayaran dengan customer.</small></div>
                </div>
                @endif
                <div class="revision-actions">
                <button type="submit" class="btn btn-primary" id="save-revision">Simpan Perubahan</button>
                <a class="btn btn-secondary" href="{{ $returnUrl }}">Batal</a>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('script')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const hasPayment = @json($hasPayment);
    const isKasir = @json($module === 'kasir');
    const original = @json($transaksi->transaksiDetail);
    const catalog = @json($module === 'kasir' ? $subBarang : $barang);
    const units = @json($units);
    const itemNameCollator = new Intl.Collator('id', {sensitivity: 'base', numeric: true});
    const form = document.getElementById('revision-form');
    const body = document.getElementById('revision-items');
    const errorBox = document.getElementById('edit-errors');
    const money = value => new Intl.NumberFormat('id-ID', {style: 'currency', currency: 'IDR', maximumFractionDigits: 0}).format(value);
    let saving = false;
    let counter = 0;
    function element(tag, attrs = {}, text = '') {
        const node = document.createElement(tag);
        Object.entries(attrs).forEach(([key, value]) => node.setAttribute(key, value));
        node.textContent = text;
        return node;
    }
    function recalculate() {
        let total = 0;
        body.querySelectorAll('tr').forEach(row => {
            if (!hasPayment) return;
            const subtotal = Math.round(Number(row.querySelector('[data-qty]').value) * Number(row.querySelector('[data-price]').value));
            row.querySelector('[data-subtotal]').textContent = money(subtotal);
            total += subtotal;
        });
        if (hasPayment) document.getElementById('revision-total').textContent = money(total);
    }
    function addRow(old = null) {
        const index = counter++;
        const prefix = `items[${index}]`;
        const row = element('tr');
        const itemCell = element('td');
        const selector = element('select', {class: 'form-control', required: '', name: `${prefix}[${isKasir ? 'sub_barang_id' : 'barang_id'}]`});
        selector.append(element('option', {value: '', selected: ''}, 'Pilih barang'));
        const options = catalog.filter(item => isKasir
            ? String(item.customer_id) === document.getElementById('customer_id').value && ((item.status === 'aktif' && item.barang?.status === 'aktif') || item.id === old?.sub_barang_id)
            : item.status === 'aktif' || item.id === old?.barang_id);
        options.sort((a, b) => itemNameCollator.compare(isKasir ? a.sub_nama : a.nama_barang, isKasir ? b.sub_nama : b.nama_barang));
        const placeholder = selector.options[0];
        selector.replaceChildren(placeholder);
        options.forEach(item => selector.append(element('option', {value: item.id}, isKasir ? `${item.sub_nama} (${item.satuan})` : item.nama_barang)));
        if (old && !options.some(item => item.id === (isKasir ? old.sub_barang_id : old.barang_id))) {
            selector.append(element('option', {value: isKasir ? old.sub_barang_id : old.barang_id}, old.nama_barang));
        }
        itemCell.append(selector);
        const detail = element('input', {type: 'hidden', name: `${prefix}[detail_id]`, value: old?.id ?? ''});
        const name = element('input', {type: 'hidden', name: `${prefix}[nama_barang]`, value: old?.nama_barang ?? ''});
        const barang = isKasir ? element('input', {type: 'hidden', name: `${prefix}[barang_id]`, value: old?.barang_id ?? ''}) : null;
        itemCell.append(detail, name);
        if (barang) itemCell.append(barang);
        row.append(itemCell);
        const qtyCell = element('td');
        const qty = element('input', {class: 'form-control', type: 'number', min: '0.01', step: '0.01', required: '', name: `${prefix}[jumlah]`, value: old?.jumlah ?? 1, 'data-qty': ''});
        qtyCell.append(qty); row.append(qtyCell);
        const unitCell = element('td');
        const unit = isKasir ? element('span', {}, old?.satuan ?? '') : element('select', {class: 'form-control', required: '', name: `${prefix}[satuan]`});
        unitCell.append(unit); row.append(unitCell);
        let price;
        if (hasPayment) {
            const priceCell = element('td');
            price = element('input', {class: 'form-control', type: 'number', min: '0', step: '1', required: '', name: `${prefix}[harga]`, value: old?.harga_satuan ?? 0, 'data-price': ''});
            price.readOnly = isKasir;
            priceCell.append(price); row.append(priceCell);
            const subCell = element('td', {'data-subtotal': ''}); row.append(subCell);
        }
        function updateItem(initial = false) {
            const selected = options.find(item => String(item.id) === selector.value);
            if (!initial) detail.value = '';
            if (isKasir) {
                if (selected) {
                    barang.value = selected.barang_id;
                    name.value = initial && old ? old.nama_barang : selected.sub_nama;
                    unit.textContent = initial && old ? old.satuan : selected.satuan;
                    price.value = initial && old ? old.harga_satuan : selected.harga ?? 0;
                    price.readOnly = selected.barang?.sub_kategori !== 'non_stok';
                }
            } else {
                unit.replaceChildren();
                const selectedUnit = selected?.satuan;
                const base = units[selectedUnit]?.dasar;
                Object.entries(units)
                    .filter(([label, data]) => base ? data.dasar === base : label === selectedUnit)
                    .forEach(([label]) => unit.append(element('option', {value: label}, label)));
                if (selectedUnit && ![...unit.options].some(option => option.value === selectedUnit)) {
                    unit.append(element('option', {value: selectedUnit}, selectedUnit));
                }
                if (initial && old) {
                    const originalUnit = old.satuan || selectedUnit || '';
                    if (originalUnit && ![...unit.options].some(option => option.value === originalUnit)) {
                        unit.append(element('option', {value: originalUnit}, originalUnit));
                    }
                    unit.value = originalUnit;
                }
                if (!(initial && old)) unit.value = selected?.satuan ?? '';
                name.value = initial && old ? old.nama_barang : selected?.nama_barang ?? '';
                if (hasPayment) price.value = initial && old ? old.harga_satuan : selected?.harga ?? 0;
            }
            recalculate();
        }
        selector.value = old ? (isKasir ? old.sub_barang_id : old.barang_id) : '';
        $(selector).on('change', () => updateItem());
        $(selector).select2({theme: 'bootstrap4', width: '100%', placeholder: 'Pilih barang', allowClear: true});
        const action = element('td');
        const remove = element('button', {type: 'button', class: 'btn btn-outline-danger'}, 'Hapus Item');
        remove.addEventListener('click', () => { $(selector).select2('destroy'); row.remove(); recalculate(); });
        action.append(remove); row.append(action); body.prepend(row);
        row.addEventListener('input', recalculate);
        updateItem(true);
    }
    original.forEach(item => addRow(item));
    document.getElementById('add-item').addEventListener('click', () => addRow());
    document.getElementById('customer_id')?.addEventListener('change', () => { body.replaceChildren(); addRow(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving) return;
        if (!body.children.length) { errorBox.textContent = 'Tambahkan minimal satu item.'; errorBox.hidden = false; return; }
        saving = true;
        const save = document.getElementById('save-revision');
        save.disabled = true; save.textContent = 'Menyimpan...'; errorBox.hidden = true;
        try {
            const response = await fetch(form.getAttribute('action'), {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}});
            const result = await response.json();
            if (!response.ok) throw new Error(result.errors ? Object.values(result.errors).flat().join('\n') : result.message || 'Gagal menyimpan perubahan.');
            alert(result.message);
            window.location.assign(@json($returnUrl));
        } catch (error) {
            errorBox.textContent = error.message || 'Gagal menyimpan perubahan. Periksa koneksi lalu muat ulang transaksi sebelum mencoba kembali.';
            errorBox.hidden = false;
        } finally {
            saving = false; save.disabled = false; save.textContent = 'Simpan Perubahan';
        }
    });
});
</script>
@endsection

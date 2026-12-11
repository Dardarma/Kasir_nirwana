@extends('layouts.app')
@section('content-header')
    <h2>
        Input Barang
    </h2>
@endsection
@section('content')

    <div class="card mt-4">
        <div class="card-header">
            <div class="row align-items-center">

                <div class="col-12 col-md">
                    <div class="d-flex flex-wrap justify-content-md-end align-items-center gap-2">

                        <form method="GET" action="/sub-barang"
                            class="d-flex flex-wrap align-items-center gap-2">
                            <div class="input-group input-group-sm mx-1" style="width: 80px;">
                                <select class="custom-select" name="paginate" onchange="this.form.submit()">
                                    <option value="10" {{ request('paginate') == 10 ? 'selected' : '' }}>10</option>
                                    <option value="25" {{ request('paginate') == 25 ? 'selected' : '' }}>25</option>
                                    <option value="50" {{ request('paginate') == 50 ? 'selected' : '' }}>50</option>
                                    <option value="100" {{ request('paginate') == 100 ? 'selected' : '' }}>100</option>
                                </select>
                            </div>
                            <div class="input-group input-group-sm mx-1" style="width: 260px;">
                                <input type="text" name="search" class="form-control" placeholder="Cari sub barang / customer"
                                    value="{{ request('search') }}">
                                <div class="input-group-append ">
                                    <button type="submit" class="btn btn-default">
                                        <i class="fas fa-search"></i>
                                    </button>
                                </div>
                            </div>
                        </form>

                        <button type="button" class="btn btn-info btn-sm" data-toggle="modal" data-target="#add">Tambah
                            Barang</button>
                    </div>
                </div>
            </div>
        </div>



        <div class="card-body">
            <div class="table-responsive">
                <div class="table-wrapper" style="overflow-x: auto; border-radius: 10px;">
                    <table id="data" class="table table-bordered table-hover"
                        style="border-radius: 10px; min-width: 900px;">
                        <thead style="background-color: #578FCA; color: white;">
                            <tr>
                                <th style="min-width: 60px; white-space: nowrap;">No</th>
                                <th style="min-width: 150px; white-space: nowrap;">Nama Barang</th>
                                <th style="min-width: 80px; white-space: nowrap;">Nama Sub</th>
                                <th style="min-width: 80px; white-space: nowrap;">Customer</th>
                                <th style="min-width: 80px; white-space: nowrap;">Harga</th>
                                <th style="min-width: 80px; white-space: nowrap;">Satuan</th>
                                <th style="min-width: 120px; white-space: nowrap;">Konversi ke satuan dasar</th>
                                <th style="min-width: 120px; white-space: nowrap;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>

                            @if (count($produk) == 0)
                                <tr>
                                    <td colspan="7" class="text-center">Data not found</td>
                                </tr>
                            @endif
                            @foreach ($produk as $key => $item)
                                <tr>
                                    <td style="white-space: nowrap;">{{ $key + 1 }}</td>
                                    <td style="white-space: nowrap;">{{ $item->barang->nama_barang }}</td>
                                    <td style="white-space: nowrap;">{{ $item->sub_nama }}</td>
                                    <td style="white-space: nowrap;">{{ $item->customer?->name ?? '-' }}</td>
                                    <td style="white-space: nowrap;">{{ $item->barang?->isNonStok() ? 'Isi di kasir' : format_rupiah($item->harga) }} </td>
                                    <td style="white-space: nowrap;">{{ $item->satuan }}</td>
                                    <td
                                        style="white-space: nowrap; max-width: 300px; overflow: hidden; text-overflow: ellipsis;">
                                        {{ isset($conversions[$item->satuan]) ? format_jumlah($conversions[$item->satuan]['faktor']) . ' ' . $item->satuan_terkecil : '-' }}</td>
                                    <td style="white-space: nowrap;">
                                        <a class="btn btn-warning btn-sm btn-edit" data-toggle="modal" data-target="#edit"
                                            data-id = "{{ $item->id }}" data-barang-id = "{{ $item->barang_id }}"
                                            data-nama-barang = "{{ $item->barang->nama_barang }}"
                                            data-barang-satuan = "{{ $item->barang->satuan }}"
                                            data-barang-non-stok = "{{ (int) $item->barang->isNonStok() }}"
                                            data-sub-nama = "{{ $item->sub_nama }}"
                                            data-customer-id = "{{ $item->customer_id }}"
                                            data-customer-name = "{{ $item->customer?->name ?? '' }}"
                                            data-harga = "{{ $item->harga }}" data-satuan = "{{ $item->satuan }}"><small>Edit</small></a>
                                        <a class="btn btn-danger btn-sm btn-delete" data-toggle="modal"
                                            data-target="#delete" data-id="{{ $item->id }}"
                                            data-nama_barang="{{ $item->sub_nama }}"><small>Hapus</small></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="row justify-content-end">
            <div class="col-auto m-2">
                <p>Showing {{ $produk->firstItem() }} to {{ $produk->lastItem() }} of {{ $produk->total() }} entries</p>
            </div>
            <div class="col-auto m-2">
                {{ $produk->appends(request()->query())->links() }}
            </div>
        </div>
    </div>
    </div>
    @include('sub-barang.partials.create-modal')
    @include('sub-barang.partials.edit-modal')

    {{-- Modal Delete Confirmation --}}
    <div class="modal fade" id="delete" tabindex="-1" role="dialog" aria-labelledby="deleteModalLabel"
        aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteModalLabel">Konfirmasi Hapus</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form method="post" id="delete-form">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <p id="delete-message">Apakah Anda yakin ingin menghapus barang ini?</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger">Ya, Hapus</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

@endsection
@section('script')
    <script>
        $(document).ready(function() {
            const conversions = {{ Illuminate\Support\Js::from($conversions) }};
            const updateUnitOptions = select => {
                const option = select.selectedOptions[0];
                const form = select.form;
                const unit = form.elements.namedItem('satuan');
                const price = form.elements.namedItem('harga');
                if (!unit || !price) return;

                const nonStok = option?.dataset.nonStok === '1';
                price.closest('.form-group').hidden = price.disabled = nonStok;
                isiPilihanSatuan(unit, option?.dataset.satuan, conversions);
                $(unit).trigger('change');
            };
            $('.select2-remote').each(function () {
                const select = $(this);
                select.select2({
                    theme: 'bootstrap4',
                    width: '100%',
                    allowClear: true,
                    placeholder: select.data('placeholder'),
                    dropdownParent: select.closest('.modal'),
                    minimumInputLength: 0,
                    ajax: {
                        url: @json(route('sub_barang.options', [], false)),
                        dataType: 'json',
                        delay: 250,
                        data: params => ({
                            type: select.data('type'),
                            q: params.term || '',
                            page: params.page || 1
                        }),
                        processResults: response => ({
                            results: response.results,
                            pagination: response.pagination
                        }),
                        cache: true
                    }
                });
                if (select.data('type') === 'barang') {
                    select.on('select2:select', function (event) {
                        const item = event.params.data;
                        const option = this.options[this.selectedIndex];
                        option.dataset.satuan = item.satuan;
                        option.dataset.nonStok = item.non_stok ? '1' : '0';
                        updateUnitOptions(this);
                    });
                }
            });
            $('#add_satuan_select, #satuan').on('change', function() {
                const conversion = conversions[this.value];
                const input = this.form.querySelector('[data-konversi]');
                input.value = conversion ? formatJumlah(conversion.faktor) + ' ' + conversion.dasar : '';
            });

            $('#add_nama_barang, #nama_barang').on('change', function () {
                updateUnitOptions(this);
            });
            // Ketika modal edit dibuka, check satuan yang sudah terpilih
            $('#edit').on('shown.bs.modal', function () {
                // Trigger change event untuk set readonly berdasarkan satuan yang sudah dipilih
                var currentSatuan = $('#satuan').val();
                if (currentSatuan) {
                    $('#satuan').trigger('change');
                }
            });

            // ===== EDIT BUTTON CLICK HANDLER =====
            $('.btn-edit').on('click', function() {
                var id = $(this).data('id');
                var barang_id = $(this).data('barang-id');
                var sub_nama = $(this).data('sub-nama');
                var customer_id = $(this).data('customer-id');
                var satuan = $(this).data('satuan');
                var harga = $(this).data('harga');

                console.log('Data loaded:', {
                    id: id,
                    barang_id: barang_id,
                    sub_nama: sub_nama,
                    customer_id: customer_id,
                    satuan: satuan,
                    harga: harga
                });

                // Set values to existing form fields dengan ID asli
                $('#nama_barang, #customer').find('option').not('[value=""]').remove();
                const barangOption = new Option($(this).data('nama-barang'), barang_id, true, true);
                barangOption.dataset.satuan = $(this).data('barang-satuan');
                barangOption.dataset.nonStok = String($(this).data('barang-non-stok'));
                $('#nama_barang').append(barangOption).trigger('change');
                $('#sub_nama').val(sub_nama); // Nama sub barang
                $('#customer').append(new Option($(this).data('customer-name'), customer_id, true, true)).trigger('change');
                $('#satuan').val(satuan); // Set satuan
                $('#harga').val(harga);

                // Perbarui tampilan konversi
                $('#satuan').trigger('change');

                // Set the form action to the correct URL
                $('#edit form').attr('action', '/sub-barang/' + id);
            });

            // ===== DELETE BUTTON HANDLER =====
            $('.btn-delete').on('click', function() {
                const id = $(this).attr('data-id');
                const nama_barang = $(this).attr('data-nama_barang');

                // Set the form action to the correct URL using the route
                $('#delete-form').attr('action', '/sub-barang/delete/' + id);

                // Set the confirmation message
                $('#delete-message').html(
                    `Apakah Anda yakin ingin menghapus sub barang <strong>${escapeHtmlText(nama_barang)}</strong>?`
                );
            });
        });
    </script>
@endsection

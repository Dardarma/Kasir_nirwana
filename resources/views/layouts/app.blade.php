<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Nirwana</title>
    <script>
        const quantityFormatter = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });

        function formatJumlah(value) {
            const number = Number(value);
            return Number.isFinite(number) ? quantityFormatter.format(number) : '–';
        }

        function isiPilihanSatuan(select, satuanBarang, conversions, selected = satuanBarang) {
            const base = conversions[satuanBarang]?.dasar;
            select.replaceChildren(new Option('Pilih satuan', ''));
            for (const [unit, conversion] of Object.entries(conversions)) {
                if (conversion.dasar === base) select.add(new Option(unit, unit));
            }
            select.value = Array.from(select.options).some(option => option.value === selected) ? selected : '';
        }

        function normalizeCurrencyDigits(value, fromRaw = false) {
            const str = String(value ?? '').trim();
            if (str === '') return '';
            const source = fromRaw && /^\d+\.0{1,2}$/.test(str) ? str.split('.')[0] : str;
            return source.replace(/[^\d]/g, '').replace(/^0+(?=\d)/, '');
        }

        function formatRibuan(value, fromRaw = false) {
            const digits = normalizeCurrencyDigits(value, fromRaw);
            if (digits === '') return '';
            return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }

        function isCurrencyInput(element) {
            if (!(element instanceof HTMLInputElement)) return false;
            if (element.dataset.currencyBound === '1' || element.dataset.currencyDisplay === '1') return false;
            if (element.type !== 'number') return false;
            return /(harga|bayar|kembalian)/i.test(element.name || '') || element.hasAttribute('data-price');
        }

        function attachCurrencyFormatter(raw) {
            if (!isCurrencyInput(raw)) return;
            raw.dataset.currencyBound = '1';

            const proto = HTMLInputElement.prototype;
            const nativeValueDesc = Object.getOwnPropertyDescriptor(proto, 'value');
            const nativeReadOnlyDesc = Object.getOwnPropertyDescriptor(proto, 'readOnly');
            const nativeDisabledDesc = Object.getOwnPropertyDescriptor(proto, 'disabled');
            const nativeRequiredDesc = Object.getOwnPropertyDescriptor(proto, 'required');

            const defaultRawValue = normalizeCurrencyDigits(raw.defaultValue, true);
            const initialRawValue = normalizeCurrencyDigits(nativeValueDesc.get.call(raw), true);

            const display = document.createElement('input');
            display.type = 'text';
            display.inputMode = 'numeric';
            display.autocomplete = 'off';
            display.className = raw.className;
            if (raw.hasAttribute('data-price')) display.classList.add('text-right');
            display.placeholder = raw.placeholder;
            display.style.cssText = raw.style.cssText;
            display.dataset.currencyDisplay = '1';
            display.readOnly = nativeReadOnlyDesc.get.call(raw);
            display.disabled = nativeDisabledDesc.get.call(raw);
            display.required = nativeRequiredDesc.get.call(raw);
            display.value = formatRibuan(initialRawValue);

            raw._currencyDisplay = display;
            nativeRequiredDesc.set.call(raw, false);
            raw.type = 'hidden';
            nativeValueDesc.set.call(raw, initialRawValue);
            raw.insertAdjacentElement('afterend', display);

            const syncValueFromRaw = (value) => {
                const digits = normalizeCurrencyDigits(value, true);
                nativeValueDesc.set.call(raw, digits);
                display.value = formatRibuan(digits);
            };

            Object.defineProperty(raw, 'value', {
                configurable: true,
                get() {
                    return nativeValueDesc.get.call(raw);
                },
                set(next) {
                    syncValueFromRaw(next);
                },
            });

            Object.defineProperty(raw, 'readOnly', {
                configurable: true,
                get() {
                    return display.readOnly;
                },
                set(next) {
                    const flag = Boolean(next);
                    nativeReadOnlyDesc.set.call(raw, flag);
                    display.readOnly = flag;
                },
            });

            Object.defineProperty(raw, 'disabled', {
                configurable: true,
                get() {
                    return nativeDisabledDesc.get.call(raw);
                },
                set(next) {
                    const flag = Boolean(next);
                    nativeDisabledDesc.set.call(raw, flag);
                    display.disabled = flag;
                },
            });

            Object.defineProperty(raw, 'required', {
                configurable: true,
                get() {
                    return display.required;
                },
                set(next) {
                    display.required = Boolean(next);
                },
            });

            raw.focus = function (...args) {
                display.focus(...args);
            };

            display.addEventListener('input', () => {
                const selectionStart = display.selectionStart ?? display.value.length;
                const digitsBeforeCaret = display.value.slice(0, selectionStart).replace(/[^\d]/g, '').length;
                const digits = normalizeCurrencyDigits(display.value);
                const formatted = formatRibuan(digits);

                display.value = formatted;
                nativeValueDesc.set.call(raw, digits);

                let caretPos = 0;
                let seenDigits = 0;
                while (caretPos < formatted.length && seenDigits < digitsBeforeCaret) {
                    if (/\d/.test(formatted[caretPos])) seenDigits++;
                    caretPos++;
                }
                if (digits === '0' && digitsBeforeCaret === 0) caretPos = formatted.length;
                try {
                    display.setSelectionRange(caretPos, caretPos);
                } catch (_) {}

                raw.dispatchEvent(new Event('input', { bubbles: true }));
            });

            display.addEventListener('change', () => {
                raw.dispatchEvent(new Event('change', { bubbles: true }));
            });

            if (raw.form) {
                raw.form.addEventListener('reset', () => {
                    syncValueFromRaw(defaultRawValue);
                });
            }
        }

        function initCurrencyInputs(root = document) {
            if (root instanceof HTMLInputElement) {
                attachCurrencyFormatter(root);
                return;
            }
            if (!root || typeof root.querySelectorAll !== 'function') return;
            root.querySelectorAll('input[type="number"]').forEach(attachCurrencyFormatter);
        }

        document.addEventListener('DOMContentLoaded', () => {
            initCurrencyInputs(document);
            const observer = new MutationObserver((mutations) => {
                mutations.forEach((mutation) => {
                    mutation.addedNodes.forEach((node) => {
                        if (node instanceof HTMLElement) initCurrencyInputs(node);
                    });
                });
            });
            observer.observe(document.body, { childList: true, subtree: true });
        });

        document.addEventListener('click', (event) => {
            const label = event.target instanceof Element ? event.target.closest('label[for]') : null;
            if (!label) return;
            const target = document.getElementById(label.getAttribute('for'));
            if (target?._currencyDisplay && !target._currencyDisplay.disabled) {
                event.preventDefault();
                target._currencyDisplay.focus();
            }
        });

        function escapeHtmlText(value) {
            const element = document.createElement('span');
            element.textContent = value;
            return element.innerHTML;
        }
    </script>


    <!-- Font Awesome -->
    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="{{ asset('plugins/fontawesome-free/css/all.min.css') }}">
    <!-- Ionicons -->
    <link rel="stylesheet" href="https://code.ionicframework.com/ionicons/2.0.1/css/ionicons.min.css">
    <!-- Tempusdominus Bootstrap 4 -->
    <link rel="stylesheet"
        href="{{ asset('plugins/tempusdominus-bootstrap-4/css/tempusdominus-bootstrap-4.min.css') }}">
    <!-- Theme style -->
    <link rel="stylesheet" href="{{ asset('dist/css/adminlte.min.css') }}">
    <!-- overlayScrollbars -->
    <link rel="stylesheet" href="{{ asset('plugins/overlayScrollbars/css/OverlayScrollbars.min.css') }}">
    <!-- Daterange picker -->
    <link rel="stylesheet" href="{{ asset('plugins/daterangepicker/daterangepicker.css') }}">
    <!-- Select2 -->
    <link rel="stylesheet" href="{{ asset('plugins/select2/css/select2.min.css') }}">
    <link rel="stylesheet" href="{{ asset('plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css') }}">
    <!-- SweetAlert2 -->
    <link rel="stylesheet" href="{{ asset('plugins/sweetalert2-theme-bootstrap-4/bootstrap-4.min.css') }}">
    <style>
        :root {
            --form-control-height: calc(2.25rem + 2px);
        }

        select.form-control:not([size]):not([multiple]) {
            height: var(--form-control-height);
            padding-top: .375rem;
            padding-bottom: .375rem;
            line-height: 1.5;
        }

        .select2-container {
            width: 100% !important;
        }

        .select2-container .select2-selection--single {
            height: var(--form-control-height);
            padding: 0;
            border: 1px solid #ced4da;
            border-radius: .25rem;
            box-sizing: border-box;
        }

        .select2-container .select2-selection--single .select2-selection__rendered {
            height: 100%;
            padding: .375rem 2rem .375rem .75rem;
            line-height: 1.5;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            box-sizing: border-box;
        }

        .select2-container .select2-selection--single .select2-selection__arrow {
            top: 0;
            right: .25rem;
            height: 100%;
        }

        .select2-results__option {
            line-height: 1.35;
            padding: .5rem .75rem;
            white-space: normal;
        }
        .table-sort-button {
            border: 0;
            background: transparent;
            color: inherit;
            font-size: .8rem;
            line-height: 1;
            margin-left: .35rem;
            padding: .2rem;
            cursor: pointer;
            vertical-align: middle;
        }
        .table-sort-button:focus { outline: 2px solid currentColor; outline-offset: 2px; }
    </style>
    <link rel="stylesheet" href="{{ asset('css/app-responsive.css') }}">
    @yield('styles')
</head>

<body class="hold-transition sidebar-mini layout-fixed">
    <div class="wrapper">

        <!-- Preloader -->
        <div class="preloader flex-column justify-content-center align-items-center">
            <img class="animation__shake" src="{{ asset('dist/img/nirwana.png') }}" alt="" height="60"
                width="60">
        </div>

        <!-- Navbar -->
        <nav class="main-header navbar navbar-expand navbar-white navbar-light">
            <!-- Left navbar links -->
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link" data-widget="pushmenu" href="#" role="button"><i
                            class="fas fa-bars"></i></a>
                </li>
                <li class="nav-item d-flex align-items-center ml-2">
                    <a href="{{ route('home') }}" aria-label="Nirwana">
                        <img src="{{ asset('dist/img/nirwana.png') }}" alt="Nirwana" style="height: 36px; width: auto;">
                    </a>
                </li>

            </ul>

            <!-- Right navbar links -->
            <ul class="navbar-nav ml-auto">
                <li class="nav-item d-flex align-items-center mr-2 navbar-user-name">
                    <span class="text-muted"><i class="fas fa-user mr-1"></i>{{ auth()->user()->name }}</span>
                </li>
                <li class="nav-item">
                    <form action="{{ route('logout', [], false) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-link nav-link" title="Keluar">
                            <i class="fas fa-sign-out-alt"></i> <span class="logout-label">Keluar</span>
                        </button>
                    </form>
                </li>
            </ul>
        </nav>
        <!-- /.navbar -->

        <!-- Main Sidebar Container -->
        <aside class="main-sidebar sidebar-dark-primary elevation-4">
            <!-- Brand Logo -->
            <a href="{{ route('home') }}" class="brand-link" aria-label="Nirwana">
                <img src="{{ asset('dist/img/nirwana.png') }}" alt="" class="brand-image img-circle elevation-3"
                    width="33" height="33" style="opacity: .8">
                <span class="brand-text font-weight-light">Nirwana</span>
            </a>

            <!-- Sidebar -->
            <div class= "sidebar">
                <div class="form-inline mt-3">
                    <div class="input-group" data-widget="sidebar-search">
                        <input class="form-control form-control-sidebar" type="search" placeholder="Search"
                            aria-label="Search">
                        <div class="input-group-append">
                            <button class="btn btn-sidebar">
                                <i class="fas fa-search fa-fw"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <nav class="mt-2">
                    <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu"
                        data-accordion="false">
                        @php
                            $user = auth()->user();
                            $sidebarGroups = [
                                ['Master Data', 'fa-tachometer-alt', [
                                    ['barang.view', 'Barang', url('/barang'), 'barang'],
                                    ['barang.view', 'Master Satuan', route('satuan.index'), 'satuan*'],
                                    ['sub-barang.view', 'Sub Barang', route('sub_barang.index'), 'sub-barang'],
                                    ['customers.view', 'Pelanggan', route('customers.index'), 'customers*'],
                                    ['users.view', 'User', route('users.index'), 'users*'],
                                    ['roles.manage', 'Role & Permission', route('roles.index'), 'roles*'],
                                    ['roles.manage', 'Pengaturan Permission', route('permissions.index'), 'permissions*'],
                                ]],
                                ['Transaksi', 'fa-dollar-sign', [
                                    ['kasir.view', 'Kasir', route('kasir.index'), 'kasir*'],
                                    ['pembelian.view', 'Pembelian', route('pembelian.index'), 'pembelian*'],
                                    ['pemakaian.view', 'Pemakaian', route('pemakaian.index'), 'pemakaian*'],
                                    ['produksi.view', 'Produksi', url('/produksi'), 'produksi*'],
                                    ['laba-rugi.view', 'Laba Rugi', route('stok.laba_rugi'), 'laba-rugi'],
                                ]],
                                ['Stok', 'fa-boxes', [
                                    ['stock.view', 'Produksi', route('stok.produksi'), 'stok/produksi'],
                                    ['stock.view', 'Jadi', route('stok.jadi'), 'stok/jadi'],
                                ]],
                            ];
                            $homeLabel = $user->hasPermission('dashboard.view') ? 'Dashboard' : 'Beranda';
                        @endphp

                        <li class="nav-item">
                            <a href="{{ route('home') }}" class="nav-link {{ request()->routeIs('home') ? 'active' : '' }}">
                                <i class="nav-icon fas fa-home"></i>
                                <p>{{ $homeLabel }}</p>
                            </a>
                        </li>

                        @foreach ($sidebarGroups as [$group, $icon, $items])
                            @php
                                $allowedItems = collect($items)->filter(fn ($item) => $user->hasPermission($item[0]));
                                $groupActive = $allowedItems->contains(fn ($item) => request()->is($item[3]));
                            @endphp

                            @if ($allowedItems->isNotEmpty())
                                <li class="nav-item {{ $groupActive ? 'menu-open' : '' }}">
                                    <a href="#" class="nav-link {{ $groupActive ? 'active' : '' }}">
                                        <i class="nav-icon fas {{ $icon }}"></i>
                                        <p>{{ $group }} <i class="right fas fa-angle-left"></i></p>
                                    </a>
                                    <ul class="nav nav-treeview">
                                        @foreach ($allowedItems as [, $label, $url, $path])
                                            <li class="nav-item">
                                                <a href="{{ $url }}" class="nav-link {{ request()->is($path) ? 'active' : '' }}">
                                                    <i class="far fa-circle nav-icon"></i>
                                                    <p>{{ $label }}</p>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </li>
                            @endif
                        @endforeach

                    </ul>
                </nav>
            </div>
            <!-- /.sidebar -->
        </aside>

        <!-- Content Wrapper. Contains page content -->
        <div class="content-wrapper">
            <!-- Content Header (Page header) -->
            <div class="content-header">
                {{-- @if ($errors->any())
                    <div class="alert alert-danger">
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif --}}
                @yield('content-header')
            </div>

            <section class="content">
                <div class="container-fluid">
                    <!-- Main row -->
                    <div class="row">
                        <div class="col-md-12">

                            @yield('content')
                        </div>
                    </div>
                    <!-- /.row (main row) -->
                </div>
                <!-- /.container-fluid -->
            </section>
            <!-- /.content -->
        </div>
        <!-- /.content-wrapper -->

        <!-- Control Sidebar -->
        <aside class="control-sidebar control-sidebar-dark">
            <!-- Control sidebar content goes here -->
        </aside>
        <!-- /.control-sidebar -->
    </div>
    <!-- ./wrapper -->

    <!-- jQuery -->
    <script src="{{ asset('plugins/jquery/jquery.min.js') }}"></script>
    <!-- jQuery UI 1.11.4 -->
    <script src="{{ asset('plugins/jquery-ui/jquery-ui.min.js') }}"></script>
    <!-- Resolve conflict in jQuery UI tooltip with Bootstrap tooltip -->
    <script>
        $.widget.bridge('uibutton', $.ui.button)
    </script>
    <!-- Bootstrap 4 -->
    <script src="{{ asset('plugins/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <!-- daterangepicker -->
    <script src="{{ asset('plugins/moment/moment.min.js') }}"></script>
    <script src="{{ asset('plugins/daterangepicker/daterangepicker.js') }}"></script>
    <!-- Tempusdominus Bootstrap 4 -->
    <script src="{{ asset('plugins/tempusdominus-bootstrap-4/js/tempusdominus-bootstrap-4.min.js') }}"></script>
    <!-- overlayScrollbars -->
    <script src="{{ asset('plugins/overlayScrollbars/js/jquery.overlayScrollbars.min.js') }}"></script>
    <!-- AdminLTE App -->
    <script src="{{ asset('dist/js/adminlte.js') }}"></script>
    <!-- Select2 -->
    <script src="{{ asset('plugins/select2/js/select2.full.min.js') }}"></script>
    <!-- SweetAlert2 -->
    <script src="{{ asset('plugins/sweetalert2/sweetalert2.all.min.js') }}"></script>
    @yield('script')

    <script>
        // Add client-side sort controls to the identifying and classification columns across modules.
        const sortableColumnNames = new Set([
            'nama', 'nama barang', 'barang', 'nama sub', 'nama customer', 'customer',
            'satuan', 'satuan terkecil', 'kategori', 'sub kategori', 'status',
            'kode transaksi', 'tanggal', 'role', 'permission', 'user', 'jenis', 'bergantung pada'
        ]);
        document.querySelectorAll('table thead th').forEach((header, columnIndex) => {
            const label = header.textContent.trim().replace(/\s+/g, ' ').toLocaleLowerCase('id');
            const table = header.closest('table');
            if (!sortableColumnNames.has(label) || !table?.tBodies.length) return;

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'table-sort-button';
            button.textContent = '↕';
            button.setAttribute('aria-label', `Urutkan ${header.textContent.trim()}`);
            button.title = `Urutkan ${header.textContent.trim()}`;
            header.appendChild(button);

            let direction = 0;
            const collator = new Intl.Collator('id', {sensitivity: 'base', numeric: true});
            button.addEventListener('click', () => {
                direction = direction === 1 ? -1 : 1;
                button.textContent = direction === 1 ? '↑' : '↓';
                header.setAttribute('aria-sort', direction === 1 ? 'ascending' : 'descending');
                const body = table.tBodies[0];
                if (!body) return;
                const rows = Array.from(body.rows);
                const sortable = rows.filter(row => row.cells.length > columnIndex && !Array.from(row.cells).some(cell => cell.colSpan > 1));
                const fixed = rows.filter(row => !sortable.includes(row));
                sortable.sort((a, b) => {
                    const aText = a.cells[columnIndex].innerText.trim();
                    const bText = b.cells[columnIndex].innerText.trim();
                    if (label === 'tanggal') {
                        const dateValue = value => {
                            const match = value.match(/^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$/);
                            if (match) return new Date(Number(match[3]), Number(match[2]) - 1, Number(match[1])).getTime();
                            const parsed = Date.parse(value);
                            return Number.isNaN(parsed) ? null : parsed;
                        };
                        const aDate = dateValue(aText);
                        const bDate = dateValue(bText);
                        if (aDate !== null && bDate !== null) return direction * (aDate - bDate);
                    }
                    return direction * collator.compare(aText, bText);
                });
                [...sortable, ...fixed].forEach(row => body.appendChild(row));

                const numberHeader = table.tHead?.rows[0]?.cells[0]?.textContent.trim().toLocaleLowerCase('id');
                if (numberHeader === 'no' || numberHeader.startsWith('no ')) {
                    sortable.forEach((row, index) => { row.cells[0].textContent = index + 1; });
                }
            });
        });

        //Initialize Select2 Elements
        $('.select2').select2()

        //Initialize Select2 Elements
        $('.select2bs4').select2({
            theme: 'bootstrap4'
        })

        // Initialize single-input date range filters that submit immediately on selection or reset.
        $('.js-date-range-filter').each(function () {
            const $input = $(this);
            const $group = $input.closest('.date-range-filter-group');
            const $from = $group.find('input[name="tanggal_dari"]');
            const $to = $group.find('input[name="tanggal_sampai"]');
            const form = $input.closest('form')[0];

            const startVal = $from.val();
            const endVal = $to.val();
            const options = {
                autoUpdateInput: false,
                autoApply: true,
                opens: 'left',
                locale: {
                    format: 'DD/MM/YYYY',
                    separator: ' - ',
                    applyLabel: 'Terapkan',
                    cancelLabel: 'Reset',
                    daysOfWeek: ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'],
                    monthNames: [
                        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
                    ],
                    firstDay: 1,
                },
            };

            if (startVal) {
                options.startDate = moment(startVal, 'YYYY-MM-DD');
            }
            if (endVal) {
                options.endDate = moment(endVal, 'YYYY-MM-DD');
            } else if (startVal) {
                options.endDate = moment(startVal, 'YYYY-MM-DD');
            }

            $input.daterangepicker(options);

            $input.on('apply.daterangepicker', function (event, picker) {
                $from.val(picker.startDate.format('YYYY-MM-DD'));
                $to.val(picker.endDate.format('YYYY-MM-DD'));
                $input.val(picker.startDate.format('DD/MM/YYYY') + ' - ' + picker.endDate.format('DD/MM/YYYY'));
                if (form) form.submit();
            });

            $group.find('.js-date-range-clear').on('click', function () {
                $from.val('');
                $to.val('');
                $input.val('');
                if (form) form.submit();
            });
        });

        const flashToast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 2500,
            timerProgressBar: true,
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer)
                toast.addEventListener('mouseleave', Swal.resumeTimer)
            }
        })

        @if (session('success'))
            flashToast.fire({
                icon: 'success',
                title: @json(session('success'))
            })
        @endif

        @if (session('error'))
            flashToast.fire({
                icon: 'error',
                title: @json(session('error'))
            })
        @endif

        @if ($errors->any())
            flashToast.fire({
                icon: 'error',
                title: 'Validasi gagal',
                html: @json(implode('<br>', $errors->all()))
            })
        @endif
    </script>
</body>

</html>

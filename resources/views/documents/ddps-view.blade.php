@extends('layouts.app')

@section('title', 'DDPS Extracted Data - ' . $document->original_name)

@push('styles')
<style>
    .dt-controls {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        margin-bottom: 12px;
        background: #f7fafc;
        padding: 10px 12px;
        border: 1px solid #cbd5e0;
        border-radius: 6px;
    }
    .dt-controls-left, .dt-controls-right {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
    }
    .dt-input, .dt-select {
        padding: 6px 10px;
        border: 1px solid #cbd5e0;
        border-radius: 4px;
        font-size: 0.92em;
    }
    .dt-input {
        min-width: 240px;
    }
    .dt-table {
        border-collapse: collapse;
        width: 100%;
        font-size: 0.9em;
    }
    .dt-table th, .dt-table td {
        border: 1px solid #cbd5e0;
        padding: 8px 10px;
    }
    .dt-table thead th {
        background: #edf2f7;
        cursor: pointer;
        user-select: none;
        white-space: nowrap;
        text-align: left;
    }
    .dt-table thead th:hover {
        background: #e2e8f0;
    }
    .dt-table tbody tr:nth-child(even) {
        background: #f8fafc;
    }
    .dt-table tbody tr:hover {
        background: #ebf8ff;
    }
    .dt-sort-ind {
        font-size: 0.8em;
        color: #718096;
        margin-left: 4px;
    }
    .dt-footer {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        margin-top: 10px;
        font-size: 0.9em;
        color: #4a5568;
    }
    .dt-pagination {
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
    }
    .dt-page-btn {
        padding: 4px 10px;
        border: 1px solid #cbd5e0;
        background: #fff;
        border-radius: 4px;
        cursor: pointer;
        font-size: 0.9em;
    }
    .dt-page-btn:hover:not(:disabled) {
        background: #edf2f7;
    }
    .dt-page-btn.active {
        background: #2b6cb0;
        color: #fff;
        border-color: #2b6cb0;
        font-weight: bold;
    }
    .dt-page-btn:disabled {
        opacity: 0.5;
        cursor: default;
    }
</style>
@endpush

@section('content')
<div style="margin-bottom: 16px;">
    <h2>DDPS - Exam Schedule &amp; Lecturer Coordinator (PIC) Data</h2>
    <p style="color: #4a5568;">
        Document: <strong>{{ $document->original_name }}</strong> (Uploaded: {{ $document->created_at->format('d M Y H:i') }})
        &nbsp;|&nbsp;
        <a href="{{ route('documents.download', $document) }}">Download Original File</a>
    </p>
</div>

<h3>Exam Schedule &amp; Lecturer Coordinator (DDPS)</h3>

@if(empty($schedule))
    <p><em>No schedule rows could be extracted automatically from the "DDPS" sheet in this file.</em></p>
@else
    <div class="dt-controls">
        <div class="dt-controls-left">
            <label>
                Show
                <select id="ddpsPageSize" class="dt-select">
                    <option value="10">10</option>
                    <option value="25" selected>25</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                    <option value="all">All</option>
                </select>
                entries
            </label>
            <label>
                Variant:
                <select id="ddpsVariantFilter" class="dt-select">
                    <option value="">All Variants</option>
                    <option value="regular">Regular</option>
                    <option value="global">Global</option>
                </select>
            </label>
        </div>
        <div class="dt-controls-right">
            <label for="ddpsSearch"><strong>Search:</strong></label>
            <input type="search" id="ddpsSearch" class="dt-input" placeholder="Search course, code, date, PIC, room...">
        </div>
    </div>

    <div style="overflow-x: auto;">
        <table id="ddpsTable" class="dt-table">
            <thead>
                <tr>
                    <th data-col="0" data-type="num" width="50">No <span class="dt-sort-ind">⇅</span></th>
                    <th data-col="1" data-type="text">Exam Date <span class="dt-sort-ind">⇅</span></th>
                    <th data-col="2" data-type="text">Time / Shift <span class="dt-sort-ind">⇅</span></th>
                    <th data-col="3" data-type="num">Duration <span class="dt-sort-ind">⇅</span></th>
                    <th data-col="4" data-type="text">Course Code <span class="dt-sort-ind">⇅</span></th>
                    <th data-col="5" data-type="text">Course Name <span class="dt-sort-ind">⇅</span></th>
                    <th data-col="6" data-type="text">Class / Variant <span class="dt-sort-ind">⇅</span></th>
                    <th data-col="7" data-type="text">Room Type <span class="dt-sort-ind">⇅</span></th>
                    <th data-col="8" data-type="text">Lecturer Coordinator (PIC) <span class="dt-sort-ind">⇅</span></th>
                </tr>
            </thead>
            <tbody id="ddpsTableBody">
                @foreach($schedule as $row)
                    <tr data-variant="{{ str_contains(strtolower($row['class_variant']), 'global') ? 'global' : 'regular' }}">
                        <td align="center" data-sort="{{ (int) $row['no'] }}">{{ $row['no'] }}</td>
                        <td><strong>{{ $row['exam_date'] }}</strong></td>
                        <td>{{ $row['time_shift'] }}</td>
                        <td align="center" data-sort="{{ is_numeric($row['duration']) ? (int) $row['duration'] : 0 }}">{{ is_numeric($row['duration']) ? $row['duration'] . ' mins' : $row['duration'] }}</td>
                        <td><code>{{ $row['course_code'] }}</code></td>
                        <td><strong>{{ $row['course_name'] }}</strong></td>
                        <td>
                            <span style="padding: 2px 6px; border-radius: 4px; background: {{ str_contains(strtolower($row['class_variant']), 'global') ? '#ebf8ff' : '#f0fff4' }}; font-weight: bold; font-size: 0.85em;">
                                {{ $row['class_variant'] }}
                            </span>
                        </td>
                        <td>{{ $row['room_type'] }}</td>
                        <td><strong>{{ $row['coordinator'] }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div id="ddpsEmptyMsg" style="display: none; padding: 16px; text-align: center; border: 1px solid #cbd5e0; border-top: none; color: #718096;">
        No matching DDPS records found.
    </div>

    <div class="dt-footer">
        <div id="ddpsInfo"></div>
        <div id="ddpsPagination" class="dt-pagination"></div>
    </div>
@endif

<p style="margin-top: 25px;">
    <a href="{{ route('documents.index') }}">&larr; Back to Documents</a>
</p>
@endsection

@push('scripts')
@if(!empty($schedule))
<script>
(function () {
    var tbody = document.getElementById('ddpsTableBody');
    var searchInput = document.getElementById('ddpsSearch');
    var pageSizeSelect = document.getElementById('ddpsPageSize');
    var variantFilter = document.getElementById('ddpsVariantFilter');
    var infoEl = document.getElementById('ddpsInfo');
    var paginationEl = document.getElementById('ddpsPagination');
    var emptyMsg = document.getElementById('ddpsEmptyMsg');
    var headers = Array.from(document.querySelectorAll('#ddpsTable thead th'));

    var allRows = Array.from(tbody.querySelectorAll('tr'));
    var currentPage = 1;
    var sortCol = null;
    var sortAsc = true;

    function cellSortValue(row, colIndex, type) {
        var cell = row.children[colIndex];
        if (!cell) return '';
        var raw = cell.getAttribute('data-sort') !== null ? cell.getAttribute('data-sort') : cell.textContent;
        raw = raw.trim();
        if (type === 'num') {
            var num = parseFloat(raw.replace(/[^\d.-]/g, ''));
            return isNaN(num) ? 0 : num;
        }
        return raw.toLowerCase();
    }

    function render() {
        var query = searchInput.value.trim().toLowerCase();
        var variant = variantFilter.value;
        var pageSizeVal = pageSizeSelect.value;

        var filtered = allRows.filter(function (row) {
            if (variant && row.getAttribute('data-variant') !== variant) {
                return false;
            }
            if (query !== '') {
                return row.textContent.toLowerCase().indexOf(query) !== -1;
            }
            return true;
        });

        if (sortCol !== null) {
            var type = headers[sortCol].getAttribute('data-type') || 'text';
            filtered.sort(function (a, b) {
                var va = cellSortValue(a, sortCol, type);
                var vb = cellSortValue(b, sortCol, type);
                if (va < vb) return sortAsc ? -1 : 1;
                if (va > vb) return sortAsc ? 1 : -1;
                return 0;
            });
        }

        var totalFiltered = filtered.length;
        var totalAll = allRows.length;
        var pageSize = pageSizeVal === 'all' ? (totalFiltered || 1) : parseInt(pageSizeVal, 10);
        var totalPages = Math.max(1, Math.ceil(totalFiltered / pageSize));
        if (currentPage > totalPages) currentPage = totalPages;

        var startIdx = (currentPage - 1) * pageSize;
        var endIdx = Math.min(startIdx + pageSize, totalFiltered);

        // Hide all rows first, then append visible slice in sorted order
        allRows.forEach(function (r) { r.style.display = 'none'; });
        var visibleRows = filtered.slice(startIdx, endIdx);
        visibleRows.forEach(function (r) {
            r.style.display = '';
            tbody.appendChild(r);
        });

        emptyMsg.style.display = totalFiltered === 0 ? 'block' : 'none';

        if (totalFiltered === 0) {
            infoEl.textContent = 'Showing 0 of ' + totalAll + ' entries';
        } else {
            var base = 'Showing ' + (startIdx + 1) + ' to ' + endIdx + ' of ' + totalFiltered + ' entries';
            if (totalFiltered !== totalAll) {
                base += ' (filtered from ' + totalAll + ' total entries)';
            }
            infoEl.textContent = base;
        }

        // Render pagination
        paginationEl.innerHTML = '';
        if (totalPages > 1) {
            function makeBtn(label, page, disabled, active) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.textContent = label;
                btn.className = 'dt-page-btn' + (active ? ' active' : '');
                btn.disabled = disabled;
                btn.addEventListener('click', function () {
                    currentPage = page;
                    render();
                });
                return btn;
            }

            paginationEl.appendChild(makeBtn('Prev', currentPage - 1, currentPage === 1, false));
            for (var p = 1; p <= totalPages; p++) {
                if (totalPages > 9 && Math.abs(p - currentPage) > 2 && p !== 1 && p !== totalPages) {
                    if (p === 2 || p === totalPages - 1) {
                        var dots = document.createElement('span');
                        dots.textContent = '...';
                        dots.style.padding = '4px 6px';
                        paginationEl.appendChild(dots);
                    }
                    continue;
                }
                paginationEl.appendChild(makeBtn(String(p), p, false, p === currentPage));
            }
            paginationEl.appendChild(makeBtn('Next', currentPage + 1, currentPage === totalPages, false));
        }
    }

    headers.forEach(function (th, idx) {
        th.addEventListener('click', function () {
            if (sortCol === idx) {
                sortAsc = !sortAsc;
            } else {
                sortCol = idx;
                sortAsc = true;
            }
            headers.forEach(function (h, i) {
                var ind = h.querySelector('.dt-sort-ind');
                if (!ind) return;
                ind.textContent = i === sortCol ? (sortAsc ? '▲' : '▼') : '⇅';
            });
            currentPage = 1;
            render();
        });
    });

    searchInput.addEventListener('input', function () {
        currentPage = 1;
        render();
    });
    pageSizeSelect.addEventListener('change', function () {
        currentPage = 1;
        render();
    });
    variantFilter.addEventListener('change', function () {
        currentPage = 1;
        render();
    });

    render();
})();
</script>
@endif
@endpush

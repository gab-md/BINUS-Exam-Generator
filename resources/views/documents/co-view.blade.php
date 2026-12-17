@extends('layouts.app')

@section('title', 'Course Outline (CO) - ' . ($document->course?->name ?? $document->original_name))

@push('styles')
<style>
    .co-toolbar {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: flex-end;
        gap: 12px;
        border-bottom: 2px solid #cbd5e0;
        margin-bottom: 16px;
    }
    .co-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
    }
    .co-tab-btn {
        padding: 8px 14px;
        border: 1px solid #cbd5e0;
        border-bottom: none;
        background: #edf2f7;
        color: #4a5568;
        border-radius: 6px 6px 0 0;
        cursor: pointer;
        font-size: 0.92em;
        font-weight: 600;
    }
    .co-tab-btn:hover {
        background: #e2e8f0;
    }
    .co-tab-btn.active {
        background: #0083c9;
        color: #fff;
        border-color: #0083c9;
    }
    .co-tab-badge {
        display: inline-block;
        padding: 1px 6px;
        border-radius: 10px;
        font-size: 0.8em;
        margin-left: 4px;
        background: rgba(0, 0, 0, 0.12);
    }
    .co-tab-btn.active .co-tab-badge {
        background: rgba(255, 255, 255, 0.25);
    }
    .co-input, .co-select {
        padding: 6px 10px;
        border: 1px solid #cbd5e0;
        border-radius: 4px;
        font-size: 0.92em;
    }
    .co-input {
        min-width: 220px;
    }
    .co-panel {
        display: none;
    }
    .co-panel.active {
        display: block;
    }
    .co-subfilter {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        margin-bottom: 12px;
        background: #f7fafc;
        padding: 8px 12px;
        border: 1px solid #cbd5e0;
        border-radius: 6px;
        font-size: 0.9em;
    }
    .co-table {
        border-collapse: collapse;
        width: 100%;
        font-size: 0.92em;
    }
    .co-table th, .co-table td {
        border: 1px solid #cbd5e0;
        padding: 8px 10px;
    }
    .co-table thead th {
        background: #edf2f7;
        text-align: left;
    }
    .co-table tbody tr:nth-child(even) {
        background: #f8fafc;
    }
    .co-table tbody tr:hover {
        background: #ebf8ff;
    }
    .co-badge {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 4px;
        font-size: 0.85em;
        font-weight: bold;
    }
    .co-badge-uts { background: #ebf8ff; color: #2b6cb0; }
    .co-badge-uas { background: #faf5ff; color: #6b46c1; }
    .co-badge-neutral { background: #edf2f7; color: #4a5568; }
    .co-empty {
        padding: 14px;
        text-align: center;
        color: #718096;
        border: 1px solid #cbd5e0;
        border-top: none;
    }
    .co-topics-list {
        columns: 2;
        column-gap: 24px;
        margin: 0;
        padding-left: 20px;
    }
    @media (max-width: 720px) {
        .co-topics-list { columns: 1; }
    }
</style>
@endpush

@section('content')
@php
    $user = auth()->user();
    $history = $picExamHistory ?? [];
    $topics = $topics ?? [];
    $coSchedule = $coSchedule ?? [];
    $distinctPeriods = collect($history)->pluck('academic_period')->filter(fn ($p) => $p && $p !== '-')->unique()->values();
    $formatPeriodLabel = static fn (?string $p): string => str_replace(
        ['Semester Ganjil', 'Semester Genap'],
        ['Odd Semester', 'Even Semester'],
        (string) $p
    );
@endphp

<div style="margin-bottom: 16px;">
    <h2 style="margin-bottom: 4px;">Course Outline: {{ $document->course?->name ?? $document->original_name }}</h2>
    <p style="color: #4a5568; margin-top: 0;">
        Document: <strong>{{ $document->original_name }}</strong> (Uploaded: {{ $document->created_at->format('d M Y H:i') }})
        &nbsp;|&nbsp;
        <a href="{{ route('documents.download', $document) }}">Download Original PDF</a>
    </p>
</div>

{{-- Tabs --}}
<div class="co-toolbar">
    <div class="co-tabs" role="tablist">
        <button type="button" class="co-tab-btn active" data-tab="lo">
            Learning Outcomes <span class="co-tab-badge">{{ count($los) }}</span>
        </button>
        <button type="button" class="co-tab-btn" data-tab="rubric">
            Assessment Rubric <span class="co-tab-badge">{{ count($rubrics) }}</span>
        </button>
        <button type="button" class="co-tab-btn" data-tab="topics">
            Topics <span class="co-tab-badge">{{ count($topics) }}</span>
        </button>
        <button type="button" class="co-tab-btn" data-tab="history">
            PIC Exam History (UTS / UAS) <span class="co-tab-badge" id="badge-history">{{ count($history) }}</span>
        </button>
    </div>
</div>

{{-- Tab 1: Learning Outcomes --}}
<div id="tab-lo" class="co-panel active">
    @if(empty($los))
        <p><em>No Learning Outcomes could be automatically extracted from this PDF. You can download and view the original file directly above.</em></p>
    @else
        <div style="overflow-x: auto;">
            <table class="co-table">
                <thead>
                    <tr>
                        <th width="120" style="text-align: center;">LO Code</th>
                        <th>Statement / Description</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($los as $lo)
                        <tr>
                            <td align="center"><strong><span style="display: inline-block; padding: 3px 8px; background: #e2e8f0; border-radius: 4px;">{{ $lo['code'] }}</span></strong></td>
                            <td>{{ $lo['description'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

{{-- Tab 2: Assessment Rubric --}}
<div id="tab-rubric" class="co-panel">
    @if(empty($rubrics))
        <p><em>No Assessment Rubric details found in this document.</em></p>
    @else
        <div style="overflow-x: auto;">
            <table class="co-table">
                <thead>
                    <tr>
                        <th rowspan="2" width="75" style="text-align: center; vertical-align: middle;">LO</th>
                        <th rowspan="2" width="240" style="text-align: center; vertical-align: middle;">Indicators</th>
                        <th colspan="4" style="text-align: center;">Proficiency Level</th>
                    </tr>
                    <tr>
                        <th style="text-align: center;">Excellent<br>(85 - 100)</th>
                        <th style="text-align: center;">Good<br>(75 - 84)</th>
                        <th style="text-align: center;">Average<br>(65 - 74)</th>
                        <th style="text-align: center;">Poor<br>(&lt;= 64)</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $rubricList = array_values($rubrics);
                        $rubricCount = count($rubricList);
                    @endphp
                    @for($idx = 0; $idx < $rubricCount; $idx++)
                        @php
                            $rubric = $rubricList[$idx];
                            $curLo = $rubric['lo'] ?? '';
                            $prevLo = $idx > 0 ? ($rubricList[$idx - 1]['lo'] ?? '') : null;
                            $isFirstInGroup = ($prevLo === null || strcasecmp($curLo, $prevLo) !== 0);
                            $rowspan = 1;
                            if ($isFirstInGroup) {
                                for ($j = $idx + 1; $j < $rubricCount; $j++) {
                                    if (strcasecmp($rubricList[$j]['lo'] ?? '', $curLo) === 0) {
                                        $rowspan++;
                                    } else {
                                        break;
                                    }
                                }
                            }
                        @endphp
                        <tr>
                            @if($isFirstInGroup)
                                <td align="center" rowspan="{{ $rowspan }}" style="vertical-align: middle; background: #fff;"><strong>{{ $curLo }}</strong></td>
                            @endif
                            <td style="vertical-align: top;">{{ $rubric['indicator'] }}</td>
                            @if(!empty($rubric['excellent']) || !empty($rubric['good']) || !empty($rubric['average']) || !empty($rubric['poor']))
                                <td style="vertical-align: top; font-size: 0.92em;">{{ $rubric['excellent'] ?? '' }}</td>
                                <td style="vertical-align: top; font-size: 0.92em;">{{ $rubric['good'] ?? '' }}</td>
                                <td style="vertical-align: top; font-size: 0.92em;">{{ $rubric['average'] ?? '' }}</td>
                                <td style="vertical-align: top; font-size: 0.92em;">{{ $rubric['poor'] ?? '' }}</td>
                            @else
                                <td colspan="4" style="vertical-align: top; font-size: 0.92em; color: #4a5568;">{{ $rubric['proficiency_summary'] ?? '' }}</td>
                            @endif
                        </tr>
                    @endfor
                </tbody>
            </table>
        </div>
    @endif
</div>

{{-- Tab 3: Topics & Schedule (No. 3 Topics & No. 7 Schedule) --}}
<div id="tab-topics" class="co-panel">
    <div style="background: #f7fafc; border: 1px solid #cbd5e0; border-radius: 6px; padding: 14px 16px; margin-bottom: 20px;">
        <h3 style="margin-top: 0; color: #2b6cb0;">Topics</h3>
        @if(empty($topics))
            <p style="margin-bottom: 0;"><em>No Topics list could be extracted from this PDF.</em></p>
        @else
            <ul class="co-topics-list">
                @foreach($topics as $topic)
                    <li style="margin-bottom: 4px;">{{ $topic }}</li>
                @endforeach
            </ul>
        @endif
    </div>

    <h3 style="color: #2b6cb0;">Schedule</h3>
    @if(empty($coSchedule))
        <p><em>No Schedule details could be extracted from this PDF.</em></p>
    @else
        @foreach($coSchedule as $group)
            <h4 style="margin-bottom: 8px; color: #2d3748;">{{ str_ireplace('Reguler', 'Regular', $group['title']) }}</h4>
            <div style="overflow-x: auto; margin-bottom: 20px;">
                <table class="co-table">
                    <thead>
                        <tr>
                            <th width="95" style="text-align: center;">Session / Mode</th>
                            <th width="95" style="text-align: center;">Related LO</th>
                            <th>Topics</th>
                            <th width="260">References</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($group['rows'] as $row)
                            <tr>
                                <td align="center" style="vertical-align: top;">
                                    <strong>{{ $row['session'] }}</strong>
                                    @if($row['mode'] !== '')
                                        <br><span class="co-badge co-badge-neutral">{{ $row['mode'] }}</span>
                                    @endif
                                </td>
                                <td align="center" style="vertical-align: top;">
                                    @foreach($row['los'] as $loItem)
                                        <div><strong>{{ $loItem }}</strong></div>
                                    @endforeach
                                </td>
                                <td style="vertical-align: top;">
                                    @if(!empty($row['topic_lines']))
                                        @foreach($row['topic_lines'] as $idx => $line)
                                            @if($idx === 0)
                                                <strong>{{ $line }}</strong>
                                            @else
                                                <div style="font-size: 0.92em; color: #4a5568;">{{ $line }}</div>
                                            @endif
                                        @endforeach
                                    @endif
                                </td>
                                <td style="vertical-align: top; font-size: 0.85em; color: #4a5568; word-break: break-word;">
                                    {{ $row['references'] ?: '-' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    @endif
</div>

{{-- Tab 4: Lecturer PIC Exam History (UTS / UAS) --}}
<div id="tab-history" class="co-panel">
    @if(empty($history))
        <p><em>No Lecturer PIC assignments or exam history found for this course yet.</em></p>
    @else
        <div class="co-subfilter">
            <label for="coHistorySearch"><strong>Search:</strong></label>
            <input type="search" id="coHistorySearch" class="co-input">

            <label for="coHistoryExamType"><strong>Exam Type:</strong></label>
            <select id="coHistoryExamType" class="co-select">
                <option value="">All (UTS &amp; UAS)</option>
                <option value="UTS">UTS (Mid Exam)</option>
                <option value="UAS">UAS (Final Exam)</option>
            </select>

            <label for="coHistoryPeriod"><strong>Academic Period:</strong></label>
            <select id="coHistoryPeriod" class="co-select">
                <option value="">All Periods</option>
                @foreach($distinctPeriods as $p)
                    <option value="{{ strtolower($p) }}">{{ $formatPeriodLabel($p) }}</option>
                @endforeach
            </select>

            <span id="coHistoryCount" style="color: #4a5568; margin-left: auto;"></span>
        </div>

        <div style="overflow-x: auto;">
            <table id="coHistoryTable" class="co-table">
                <thead>
                    <tr>
                        <th>Academic Period</th>
                        <th width="80" style="text-align: center;">Exam</th>
                        <th>Class / Variant</th>
                        <th>Lecturer PIC</th>
                        <th>Exam Title</th>
                        <th>Status</th>
                        <th>Updated</th>
                        <th width="80" style="text-align: center;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($history as $item)
                        @php
                            $canView = $item['question_id'] && (
                                ($user->isLecturer() && (int) $item['lecturer_id'] === (int) $user->id)
                                || (!$user->isLecturer() && $item['raw_status'] !== 'draft')
                            );
                            $badgeClass = $item['exam_type'] === 'UTS'
                                ? 'co-badge-uts'
                                : ($item['exam_type'] === 'UAS' ? 'co-badge-uas' : 'co-badge-neutral');
                        @endphp
                        <tr data-exam-type="{{ $item['exam_type'] }}" data-period="{{ strtolower($item['academic_period']) }}">
                            <td>{{ $formatPeriodLabel($item['academic_period']) }}</td>
                            <td align="center">
                                <span class="co-badge {{ $badgeClass }}">{{ $item['exam_type'] }}</span>
                            </td>
                            <td>{{ $item['class_label'] }}</td>
                            <td>
                                <strong>{{ $item['lecturer_name'] }}</strong>
                                @if(!empty($item['lecturer_code']))
                                    <br><small style="color: #718096;">Code: {{ $item['lecturer_code'] }}</small>
                                @endif
                            </td>
                            <td>{{ $item['exam_title'] }}</td>
                            <td>{{ $item['status_label'] }}</td>
                            <td>{{ $item['updated_at'] }}</td>
                            <td align="center">
                                @if($canView)
                                    <a href="{{ route('questions.show', $item['question_id']) }}">View</a>
                                @else
                                    <span style="color: #a0aec0;">-</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div id="coHistoryEmpty" class="co-empty" style="display: none;">No PIC exam history matches your search/filter.</div>
    @endif
</div>

<p style="margin-top: 25px;">
    <a href="{{ route('documents.index') }}">&larr; Back to Documents</a>
</p>
@endsection

@push('scripts')
<script>
(function () {
    var tabButtons = Array.from(document.querySelectorAll('.co-tab-btn'));
    var tabPanels = Array.from(document.querySelectorAll('.co-panel'));
    var storageKey = 'co_active_tab_{{ $document->id }}';

    function activateTab(tabName) {
        tabButtons.forEach(function (btn) {
            btn.classList.toggle('active', btn.getAttribute('data-tab') === tabName);
        });
        tabPanels.forEach(function (panel) {
            panel.classList.toggle('active', panel.id === 'tab-' + tabName);
        });
        try {
            sessionStorage.setItem(storageKey, tabName);
        } catch (e) {}
    }

    tabButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            activateTab(btn.getAttribute('data-tab'));
        });
    });

    try {
        var saved = sessionStorage.getItem(storageKey);
        if (saved && document.getElementById('tab-' + saved)) {
            activateTab(saved);
        }
    } catch (e) {}

    var historySearch = document.getElementById('coHistorySearch');
    var historyExamType = document.getElementById('coHistoryExamType');
    var historyPeriod = document.getElementById('coHistoryPeriod');

    function filterHistory() {
        var table = document.getElementById('coHistoryTable');
        if (!table) return;
        var rows = Array.from(table.querySelectorAll('tbody tr'));
        var q = historySearch ? historySearch.value.trim().toLowerCase() : '';
        var examTypeVal = historyExamType ? historyExamType.value : '';
        var periodVal = historyPeriod ? historyPeriod.value : '';
        var shown = 0;

        rows.forEach(function (row) {
            var match = (!examTypeVal || row.getAttribute('data-exam-type') === examTypeVal)
                && (!periodVal || row.getAttribute('data-period') === periodVal)
                && (q === '' || row.textContent.toLowerCase().indexOf(q) !== -1);
            row.style.display = match ? '' : 'none';
            if (match) shown++;
        });

        var emptyEl = document.getElementById('coHistoryEmpty');
        if (emptyEl) emptyEl.style.display = shown === 0 ? 'block' : 'none';

        var badgeEl = document.getElementById('badge-history');
        if (badgeEl) {
            badgeEl.textContent = shown === rows.length ? String(rows.length) : (shown + '/' + rows.length);
        }

        var countEl = document.getElementById('coHistoryCount');
        if (countEl) {
            countEl.textContent = 'Showing ' + shown + ' of ' + rows.length + ' entries';
        }
    }

    if (historySearch) historySearch.addEventListener('input', filterHistory);
    if (historyExamType) historyExamType.addEventListener('change', filterHistory);
    if (historyPeriod) historyPeriod.addEventListener('change', filterHistory);

    filterHistory();
})();
</script>
@endpush

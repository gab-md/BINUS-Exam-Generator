@extends('layouts.app')

@section('title', 'Documents')

@section('content')
<style>
    .icon-row { display: flex; align-items: center; gap: 8px; }
    .icon-btn { display: inline-block; background: none; border: 0; padding: 0; margin: 0; cursor: pointer; color: LinkText; line-height: 0; }
    .icon-btn svg { width: 18px; height: 18px; display: block; }
</style>
<h2>Documents</h2>

{{-- Upload form lives on this same page --}}
@if(count($uploadTypes))
    <h3>Upload Document</h3>
    <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" onsubmit="return confirm('Are you sure you want to upload this document?')">
        @csrf
        <div style="display: flex; flex-wrap: nowrap; align-items: flex-end; gap: 12px; overflow-x: auto; padding-bottom: 4px;">
            <div>
                <label for="type"><strong>Document Type</strong></label><br>
                <select id="type" name="type" required onchange="toggleCourseSelect(this.value)">
                    @foreach($uploadTypes as $value => $label)
                        <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            @if(array_key_exists('CO', $uploadTypes))
                <div id="course_select_container" style="{{ old('type', array_key_first($uploadTypes)) === 'CO' ? '' : 'display: none;' }}">
                    <label for="course_id"><strong>Course</strong></label><br>
                    <select id="course_id" name="course_id" title="Leave empty to auto-detect from Course Outline PDF">
                        <option value="">-- Auto-detect from PDF --</option>
                        @foreach($courses as $course)
                            <option value="{{ $course->id }}" @selected((int) old('course_id') === $course->id)>{{ $course->name }}</option>
                        @endforeach
                    </select>
                </div>
                <script>
                    function toggleCourseSelect(type) {
                        var container = document.getElementById('course_select_container');
                        if (container) {
                            container.style.display = (type === 'CO') ? 'block' : 'none';
                        }
                    }
                </script>
            @endif

            <div>
                <label for="file"><strong>File</strong> <small style="color: #666;">(max 10 MB)</small></label><br>
                <input type="file" id="file" name="file" required>
            </div>

            <div>
                <button type="submit">Upload</button>
            </div>
        </div>
    </form>
    <hr>
@endif

<h3>Uploaded Documents</h3>
<table border="1" cellpadding="4">
    <thead>
        <tr>
            <th>Type</th>
            <th>Course</th>
            <th>File</th>
            <th>Uploaded by</th>
            <th>Uploaded</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        @forelse($documents as $document)
            @php
                $groupKey = $document->type . '-' . ($document->course_id ?? 0);
                $isDdps = $document->type === 'DDPS';
                $isCo = $document->type === 'CO';
            @endphp
            <tr>
                <td>{{ $document->typeLabel() }}</td>
                <td>{{ $document->course?->name ?? '-' }}</td>
                <td>{{ $document->original_name }}</td>
                <td>{{ $document->uploader?->name }}</td>
                <td><time class="local-time" datetime="{{ $document->created_at->toIso8601String() }}">{{ $document->created_at->format('Y-m-d H:i') }}</time></td>
                <td>
                    <div class="icon-row">
                        {{-- Upload history popup --}}
                        <button type="button" class="icon-btn" title="Upload history" aria-label="Upload history" onclick="openHistory('{{ $groupKey }}')">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
                            </svg>
                        </button>

                        {{-- View: DDPS and CO open extracted view in the same tab, other types open in a new tab --}}
                        <a class="icon-btn" href="{{ route('documents.view', $document) }}" @unless($isDdps || $isCo) target="_blank" rel="noopener" @endunless title="{{ $isDdps ? 'View Extracted DDPS' : ($isCo ? 'View Extracted Course Outline' : 'View') }}" aria-label="{{ $isDdps ? 'View Extracted DDPS' : ($isCo ? 'View Extracted Course Outline' : 'View') }}">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                        </a>

                        {{-- Download --}}
                        <a class="icon-btn" href="{{ route('documents.download', $document) }}" title="{{ $isDdps ? 'Download Original File' : 'Download' }}" aria-label="{{ $isDdps ? 'Download Original File' : 'Download' }}">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        </a>
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="6">No documents found.</td></tr>
        @endforelse
    </tbody>
</table>

<dialog id="history-dialog" onclick="if (event.target === this) this.close()">
    <h3>Upload History</h3>
    <table border="1" cellpadding="4">
        <thead>
            <tr><th>No.</th><th>Document Name</th><th>Date Uploaded</th><th></th></tr>
        </thead>
        <tbody id="history-body"></tbody>
    </table>
    <p><button type="button" onclick="this.closest('dialog').close()">Close</button></p>
</dialog>

<script>
    const uploadHistory = @json($history);

    const eyeSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
    const downloadSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>';

    function formatUploadDate(iso){
        const d = new Date(iso);
        const date = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'long', year: 'numeric' }).format(d);
        const time = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(d);
        return date + ', ' + time;
    }

    function makeIconLink(url, label, svg, newTab){
        const a = document.createElement('a');
        a.className = 'icon-btn';
        a.href = url;
        a.title = label;
        a.setAttribute('aria-label', label);
        if (newTab) { a.target = '_blank'; a.rel = 'noopener'; }
        a.innerHTML = svg;
        return a;
    }

    function openHistory(key){
        const isDdps = key.startsWith('DDPS-');
        const isCo = key.startsWith('CO-');
        const body = document.getElementById('history-body');
        body.innerHTML = '';
        (uploadHistory[key] || []).forEach((item, i) => {
            const tr = body.insertRow();
            tr.insertCell().textContent = (i + 1) + '.';
            tr.insertCell().textContent = item.name;
            tr.insertCell().textContent = formatUploadDate(item.uploaded_at);
            const actions = tr.insertCell();
            const iconRow = document.createElement('div');
            iconRow.className = 'icon-row';
            const viewTitle = isDdps ? 'View Extracted DDPS' : (isCo ? 'View Extracted Course Outline' : 'View');
            const openInNewTab = !(isDdps || isCo);
            if (i === 0) iconRow.append(makeIconLink(item.view_url, viewTitle, eyeSvg, openInNewTab));
            iconRow.append(makeIconLink(item.download_url, isDdps ? 'Download Original File' : 'Download', downloadSvg, false));
            actions.append(iconRow);
        });
        document.getElementById('history-dialog').showModal();
    }

    document.querySelectorAll('time.local-time').forEach(el => {
        el.textContent = formatUploadDate(el.getAttribute('datetime'));
    });
</script>
@endsection
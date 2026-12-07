@extends('layouts.app')

@section('title', 'Exam')

@section('content')
<h2>{{ $question->title ?: 'Exam' }}</h2>
<p style="color: #4a5568; margin-top: 0;">
    {{ $question->courseLabel() }} &nbsp;|&nbsp; Lecturer: <strong>{{ $question->lecturer?->name ?? '-' }}</strong> &nbsp;|&nbsp; Status: <strong>{{ $question->statusLabel() }}</strong>
</p>

@if($question->deputy_notes && in_array($question->status, ['revision_requested'], true))
    <div class="bm-notice-banner" role="alert">
        <div><strong>Deputy notes for SCC:</strong> {{ $question->deputy_notes }}</div>
        <button type="button" class="bm-notice-close" onclick="this.closest('.bm-notice-banner').style.display='none'" title="Dismiss">&times;</button>
    </div>
@endif

@php($role = auth()->user()->role)

@if($role === 'scc')
    <p style="margin-bottom: 16px;">
        <a href="{{ route('questions.preview.saved', [$question, 'v' => $question->updated_at?->timestamp]) }}"
           target="_blank"
           rel="noopener"
           style="display: inline-block; padding: 6px 13px; border: 1px solid #cbd5e0; border-radius: 4px; background: #f8fafc; font-weight: 600;">
            Preview in New Tab
        </a>
    </p>

    @if($question->status === 'submitted')
        <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-bottom: 16px;">
            <form method="POST" action="{{ route('questions.generate', $question) }}" onsubmit="return confirm('Are you sure you want to generate this exam?')">
                @csrf
                <button type="submit">Generate</button>
            </form>

            <form method="POST" action="{{ route('questions.send-back', $question) }}" style="display: inline-flex; align-items: center; gap: 8px;" onsubmit="return confirm('Send this exam back to the lecturer for revision?')">
                @csrf
                <input type="text" name="notes" placeholder="Reason to send back (optional)" style="width: 240px;">
                <button type="submit" class="bm-btn-neutral">Send Back to Lecturer</button>
            </form>
        </div>
    @elseif(in_array($question->status, ['generated', 'revision_requested'], true))
        <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-bottom: 16px;">
            <a href="{{ route('questions.preview.saved.docx', $question) }}" style="padding: 6px 13px; border: 1px solid #cbd5e0; border-radius: 4px; background: #f8fafc; font-weight: 600;">Download Word (.docx)</a>

            <form method="POST" action="{{ route('questions.approve', $question) }}" onsubmit="return confirm('Are you sure you want to approve this exam and send it to Deputy?')">
                @csrf
                <button type="submit">Approve and send to Deputy</button>
            </form>
        </div>

        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 12px 14px; margin-bottom: 16px;">
            <form method="POST" action="{{ route('questions.reupload', $question) }}" enctype="multipart/form-data" style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
                @csrf
                <label for="reupload_file"><strong>Reupload Edited File (Word):</strong></label>
                <input type="file" id="reupload_file" name="file" accept=".doc,.docx" required>
                <button type="submit" class="bm-btn-neutral">Reupload &amp; Replace Preview</button>
            </form>
        </div>

        <form method="POST" action="{{ route('questions.send-back', $question) }}" style="display: inline-flex; align-items: center; gap: 8px; margin-bottom: 16px;" onsubmit="return confirm('Send this exam back to the lecturer for revision?')">
            @csrf
            <input type="text" name="notes" placeholder="Reason to send back (optional)" style="width: 240px;">
            <button type="submit" class="bm-btn-neutral">Send Back to Lecturer</button>
        </form>
    @endif

    <p><a href="{{ route('exam-recheck') }}">&larr; Back to Exam Generate &amp; Recheck</a></p>
@elseif($role === 'deputy')
    @include('questions._exam')
    <hr>
    @if($question->status === 'approved')
        <form method="POST" action="{{ route('questions.request-revision', $question) }}" onsubmit="return confirm('Are you sure you want to request SCC to revise this exam?')">
            @csrf
            <p><label for="deputy_notes"><strong>What should SCC revise? (optional)</strong></label><br>
                <textarea id="deputy_notes" name="deputy_notes" rows="3" cols="60">{{ old('deputy_notes') }}</textarea></p>
            <button type="submit" class="bm-btn-neutral">Request SCC revision</button>
        </form>
        <form method="POST" action="{{ route('questions.finalize', $question) }}" style="margin-top: 10px;" onsubmit="return confirm('Are you sure you want to finalize this exam to Copy Center?')">
            @csrf
            <button type="submit">Finalize</button>
        </form>
    @elseif($question->status === 'finalized')
        <form method="POST" action="{{ route('questions.request-revision', $question) }}" onsubmit="return confirm('Are you sure you want to send this finalized exam back to SCC for revision?')">
            @csrf
            <p><label for="deputy_notes"><strong>Notes for SCC revision (optional):</strong></label><br>
                <textarea id="deputy_notes" name="deputy_notes" rows="3" cols="60">{{ old('deputy_notes') }}</textarea></p>
            <button type="submit" class="bm-btn-neutral">Send Back to SCC to Revise</button>
        </form>
    @endif
    @if($question->copyCenterJob)
        <p>Copy Center: {{ $question->copyCenterJob->statusLabel() }} - <a href="{{ route('copy-center.show', $question->copyCenterJob) }}">View Copy Center</a></p>
    @endif
    <p><a href="{{ route('exam-recheck') }}">&larr; Back to Exam Recheck</a></p>
@else
    @include('questions._exam')
    <hr>
    <p><a href="{{ route('questions.index') }}">&larr; Back to My Exam Questions</a></p>
@endif
@endsection

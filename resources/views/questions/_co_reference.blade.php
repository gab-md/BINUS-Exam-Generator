@if(!empty($coDocument) && !empty($extractedCo))
    <details style="margin-bottom: 20px; background: #f7fafc; border: 1px solid #cbd5e0; border-radius: 6px; padding: 10px 15px;">
        <summary style="cursor: pointer; font-weight: bold; color: #2b6cb0; font-size: 1.05em;">
            Course Outline (CO) Reference: {{ $extractedCo['info']['course_name'] ?: $coDocument->course?->name }} ({{ $extractedCo['info']['course_code'] ?: 'CO' }})
        </summary>
        
        <div style="margin-top: 15px; font-size: 0.95em;">
            <p style="margin: 5px 0;">
                <strong>Document:</strong> {{ $coDocument->original_name }} &nbsp;|&nbsp;
                <a href="{{ route('documents.download', $coDocument) }}">Download PDF</a> &nbsp;|&nbsp;
                <a href="{{ route('documents.view', $coDocument) }}" target="_blank">View Extracted CO Page</a>
            </p>

            @if(!empty($extractedCo['info']['description']))
                <p style="margin: 8px 0; color: #4a5568;">
                    <strong>Description:</strong> {{ $extractedCo['info']['description'] }}
                </p>
            @endif

            {{-- Learning Outcomes --}}
            @if(!empty($extractedCo['los']))
                <div style="margin-top: 12px;">
                    <strong style="color: #2d3748;">Learning Outcomes (LO):</strong>
                    <table border="1" cellpadding="6" style="border-collapse: collapse; width: 100%; margin-top: 6px; background: #fff;">
                        <thead style="background: #edf2f7;">
                            <tr>
                                <th width="100">LO Code</th>
                                <th>Statement / Description</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($extractedCo['los'] as $lo)
                                <tr>
                                    <td align="center"><strong><span style="background: #e2e8f0; padding: 2px 6px; border-radius: 3px;">{{ $lo['code'] }}</span></strong></td>
                                    <td>{{ $lo['description'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            {{-- Assessment Rubric --}}
            @if(!empty($extractedCo['rubrics']))
                <div style="margin-top: 15px;">
                    <strong style="color: #2d3748;">Assessment Rubric (Study Program Specific Outcomes):</strong>
                    <table border="1" cellpadding="6" style="border-collapse: collapse; width: 100%; margin-top: 6px; background: #fff;">
                        <thead style="background: #edf2f7;">
                            <tr>
                                <th rowspan="2" width="70" style="text-align: center; vertical-align: middle;">LO</th>
                                <th rowspan="2" width="220" style="text-align: center; vertical-align: middle;">Indicators</th>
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
                            @foreach($extractedCo['rubrics'] as $rubric)
                                <tr>
                                    <td align="center" style="vertical-align: middle;"><strong>{{ $rubric['lo'] }}</strong></td>
                                    <td style="vertical-align: top;">{{ $rubric['indicator'] }}</td>
                                    @if(!empty($rubric['excellent']) || !empty($rubric['good']) || !empty($rubric['average']) || !empty($rubric['poor']))
                                        <td style="vertical-align: top; font-size: 0.9em;">{{ $rubric['excellent'] ?? '' }}</td>
                                        <td style="vertical-align: top; font-size: 0.9em;">{{ $rubric['good'] ?? '' }}</td>
                                        <td style="vertical-align: top; font-size: 0.9em;">{{ $rubric['average'] ?? '' }}</td>
                                        <td style="vertical-align: top; font-size: 0.9em;">{{ $rubric['poor'] ?? '' }}</td>
                                    @else
                                        <td colspan="4" style="vertical-align: top; font-size: 0.9em; color: #4a5568;">{{ $rubric['proficiency_summary'] ?? '' }}</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </details>
@endif

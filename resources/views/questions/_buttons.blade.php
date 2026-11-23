<p>
    @if($mode === 'create')
        <button type="button" class="js-preview">Preview</button>
        <button type="submit" name="action" value="save_draft" onclick="return confirm('Save questions as draft?')">Save draft</button>
        <button type="submit" name="action" value="submit" onclick="return confirmSubmitExam(this)">Submit to SCC</button>
    @else
        <button type="submit" name="action" value="submit" onclick="return confirmSubmitExam(this)">Save changes</button>
    @endif
</p>

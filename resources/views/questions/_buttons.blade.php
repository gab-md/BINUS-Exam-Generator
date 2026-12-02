<p>
    @if($mode === 'create')
        <button type="button" class="js-preview">Preview</button>
        <button type="button" class="js-preview-docx">Download as Word</button>
        <button type="submit" name="action" value="save_draft" onclick="return confirm('Save questions as draft?')">Save draft</button>
        @if(!empty($draft))
            <button type="submit" form="delete-draft-form" onclick="return confirm('Are you sure you want to delete this draft?')" style="color: red;">Delete draft</button>
        @endif
        <button type="submit" name="action" value="submit" onclick="return confirmSubmitExam(this)">Submit to SCC</button>
    @else
        <button type="submit" name="action" value="submit" onclick="return confirmSubmitExam(this)">Save changes</button>
    @endif
</p>

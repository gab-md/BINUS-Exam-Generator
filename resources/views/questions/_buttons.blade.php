<p>
    @if($mode === 'create')
        <button type="button" class="js-preview">Preview</button>
        <button type="submit" name="action" value="save_draft" class="bm-btn-neutral" onclick="return confirm('Save questions as draft?')">Save draft</button>
        @if(!empty($draft) && $draft->status === 'draft')
            <button type="submit" form="delete-draft-form" onclick="return confirm('Are you sure you want to delete this draft?')" style="color: red;">Delete draft</button>
        @endif
        <button type="submit" name="action" value="submit" onclick="return confirmSubmitExam(this)">Submit to SCC</button>
    @else
        <button type="submit" name="action" value="submit" onclick="return confirmSubmitExam(this)">Save changes</button>
    @endif
</p>

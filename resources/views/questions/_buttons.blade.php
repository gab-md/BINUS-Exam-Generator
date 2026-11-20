<p>
    @if($mode === 'create')
        <button type="button" class="js-preview">Preview</button>
        <button type="submit" name="action" value="save_draft" onclick="return confirm('Save questions as draft?')">Save draft</button>
        <button type="submit" name="action" value="submit" onclick="return confirm('Are you sure you want to submit these exam questions to SCC?')">Submit to SCC</button>
    @else
        <button type="submit" name="action" value="submit" onclick="return confirm('Are you sure you want to save changes to this exam?')">Save changes</button>
    @endif
</p>

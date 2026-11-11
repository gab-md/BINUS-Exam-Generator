<p>
    @if($mode === 'create')
        <button type="submit" name="action" value="save_draft">Save draft</button>
        <button type="submit" name="action" value="submit">Submit to SCC</button>
    @else
        <button type="submit" name="action" value="submit">Save changes</button>
    @endif
</p>

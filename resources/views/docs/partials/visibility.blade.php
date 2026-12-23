<div class="mb-4">
    <label for="{{ $id }}" class="block text-sm font-medium">Visibility</label>
    <select id="{{ $id }}" name="visibility" class="field-input">
        <option value="public" @selected($value === 'public')>Public in the help center</option>
        <option value="private" @selected($value === 'private')>Private: signed-in members and readers only</option>
    </select>
</div>

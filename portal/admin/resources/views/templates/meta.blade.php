<div class="grid-2">
<label>Title<input name="title" required maxlength="200" value="{{ old('title', $template->title ?? '') }}"></label>
<label>Category<select name="category" required>@foreach(\HighEpsilon\Platform\Documents\Templates::CATEGORIES as $key=>$label)<option value="{{ $key }}" @selected(old('category', $template->category ?? '')===$key)>{{ $label }}</option>@endforeach</select></label>
<label>State<input name="state" required maxlength="80" value="{{ old('state', $template->state ?? '') }}"></label>
<label>District (optional)<input name="district" maxlength="80" value="{{ old('district', $template->district ?? '') }}"></label>
<label>Department (optional)<input name="department" maxlength="150" value="{{ old('department', $template->department ?? '') }}"></label>
<label>Court (optional)<input name="court" maxlength="150" value="{{ old('court', $template->court ?? '') }}"></label>
<label>Application type (optional)<input name="application_type" maxlength="150" value="{{ old('application_type', $template->application_type ?? '') }}"></label>
<label>Deed type (required for deeds)<input name="deed_type" maxlength="80" value="{{ old('deed_type', $template->deed_type ?? '') }}"></label>
<label>Audience<select name="audience">@foreach(\HighEpsilon\Platform\Documents\Templates::AUDIENCES as $key=>$label)<option value="{{ $key }}" @selected(old('audience', $template->audience ?? 'lawyer')===$key)>{{ $label }}</option>@endforeach</select></label>
</div>

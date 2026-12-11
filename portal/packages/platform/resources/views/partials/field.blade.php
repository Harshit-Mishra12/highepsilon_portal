@php($required = !empty($field['required']))
<label @isset($anchor) id="{{ $anchor }}" @endisset @class(['has-problem' => !empty($fieldProblem)])>{{ $field['label'] }}@if($required) <span class="hint">(required)</span>@endif @if(!empty($field['unit']))<span class="hint">({{ $field['unit'] }})</span>@endif
@if(!empty($fieldProblem))<span class="field-problem">{{ $fieldProblem }}</span>@endif
@switch($field['type'])
@case('textarea')<textarea name="{{ $name }}" data-dictation-target>{{ $value }}</textarea>@break
@case('date')<input type="date" name="{{ $name }}" value="{{ $value }}">@break
@case('number')<input type="number" step="any" min="0" name="{{ $name }}" value="{{ $value }}">@break
@case('select')<select name="{{ $name }}"><option value="">— choose —</option>@foreach($field['options'] ?? [] as $option)<option @selected($value === $option)>{{ $option }}</option>@endforeach</select>@break
@default<input name="{{ $name }}" value="{{ $value }}" data-dictation-target>
@endswitch
@if(!empty($field['help']))<span class="hint">{{ $field['help'] }}</span>@endif</label>

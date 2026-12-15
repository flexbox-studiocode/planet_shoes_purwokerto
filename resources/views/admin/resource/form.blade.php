@extends('admin.layout')
@section('title', $title)
@section('content')
<h1>{{ $record->exists ? 'Ubah' : 'Tambah' }} {{ $title }}</h1>
<form method="post" action="{{ $record->exists ? route($routeName.'.update', $record) : route($routeName.'.store') }}" class="admin-form">
  @csrf
  @if($record->exists) @method('put') @endif
  @foreach($fields as $field)
    @php($value = old($field['name'], $record->{$field['name']} ?? null))
    <div class="admin-field">
      @if(($field['type'] ?? 'text') === 'checkbox')
        <input type="hidden" name="{{ $field['name'] }}" value="0">
        <label class="check"><input type="checkbox" name="{{ $field['name'] }}" value="1" @checked($value)> {{ $field['label'] }}</label>
      @else
        <label for="field-{{ $field['name'] }}">{{ $field['label'] }}</label>
        @if(($field['type'] ?? 'text') === 'textarea')
          <textarea id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" rows="4">{{ $value }}</textarea>
        @elseif(($field['type'] ?? 'text') === 'select')
          <select id="field-{{ $field['name'] }}" name="{{ $field['name'] }}">
            @foreach($field['options'] as $optionValue => $optionLabel)
              <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
            @endforeach
          </select>
        @else
          <input id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" type="{{ $field['type'] ?? 'text' }}" value="{{ $value instanceof \DateTimeInterface ? $value->format('Y-m-d\TH:i') : $value }}" @required($field['required'] ?? false)>
        @endif
      @endif
      @error($field['name'])<p class="form-error" role="alert">{{ $message }}</p>@enderror
    </div>
  @endforeach
  <button class="button dark" type="submit">Simpan</button>
</form>
@endsection
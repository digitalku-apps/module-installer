{{-- Generic fields of a step ($fields, $values). visibleWhen handled with Alpine. --}}
<div x-data="{ v: {{ Js::from(collect($fields)->mapWithKeys(fn ($f) => [$f->name => is_bool($values[$f->name] ?? null) ? (int) $values[$f->name] : (string) ($values[$f->name] ?? '')])) }} }" class="space-y-4">
    @foreach ($fields as $field)
        @php
            $value = old($field->name, $values[$field->name] ?? $field->default);
            $id = 'install-'.$field->name;
            $error = $errors->first($field->name);
        @endphp
        <div @if ($field->visibleWhen) x-show="{{ Js::from($field->visibleWhen[1]) }}.includes(String(v[{{ Js::from($field->visibleWhen[0]) }}]))" @endif>
            @if ($field->type === 'toggle')
                <input type="hidden" name="{{ $field->name }}" value="0">
                <x-dk::toggle :id="$id" :name="$field->name" :label="$field->label" :description="$field->help" value="1" :checked="(bool) $value" />
                @if ($error)<p class="mt-1 text-xs text-danger-600">{{ $error }}</p>@endif
            @else
                <x-dk::field :label="$field->label" :for="$id" :help="$field->help" :error="$error">
                    @switch($field->type)
                        @case('select')
                            <select id="{{ $id }}" name="{{ $field->name }}" class="dk-input @if ($error) dk-input-invalid @endif" x-model="v.{{ $field->name }}">
                                @foreach ($field->options as $optionValue => $optionLabel)
                                    <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
                                @endforeach
                            </select>
                            @break
                        @case('textarea')
                            <textarea id="{{ $id }}" name="{{ $field->name }}" rows="3" class="dk-input @if ($error) dk-input-invalid @endif">{{ $value }}</textarea>
                            @break
                        @case('file')
                            <input id="{{ $id }}" type="file" name="{{ $field->name }}" accept="image/*" class="block w-full text-sm text-gray-600 file:me-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm dark:text-gray-300 dark:file:bg-gray-800">
                            @break
                        @case('color')
                            <input id="{{ $id }}" type="color" name="{{ $field->name }}" value="{{ $value }}" class="h-10 w-20 cursor-pointer rounded border border-gray-300 dark:border-gray-700">
                            @break
                        @default
                            <input id="{{ $id }}" type="{{ $field->type }}" name="{{ $field->name }}"
                                   @if ($field->type !== 'password') value="{{ $value }}" @endif
                                   @if ($field->type === 'password') autocomplete="new-password" @endif
                                   class="dk-input @if ($error) dk-input-invalid @endif" dir="auto">
                    @endswitch
                </x-dk::field>
            @endif
        </div>
    @endforeach
</div>

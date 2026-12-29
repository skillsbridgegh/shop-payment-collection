<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <input class="input" id="{{ $name }}" name="{{ $name }}" value="{{ str_contains($name, 'phone') ? \App\Models\Subscription::localNumber(old($name, '')) : old($name) }}" required {{ $attrs ?? '' }}
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
    @error($name)<p class="error" id="{{ $name }}-error">{{ $message }}</p>@enderror
</div>

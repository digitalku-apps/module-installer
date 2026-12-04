<div class="flex flex-wrap items-center justify-end gap-3 pt-2">
    @if ($step->optional())
        <button type="submit" name="skip" value="1" formnovalidate class="text-sm text-gray-600 hover:underline dark:text-gray-400">{{ __('installer::installer.skip') }}</button>
    @endif
    <x-dk::button type="submit" icon-trailing="arrow-right">{{ $label ?? __('installer::installer.continue') }}</x-dk::button>
</div>

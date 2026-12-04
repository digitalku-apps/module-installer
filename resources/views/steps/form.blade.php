<x-installer::layout :step="$step" :steps="$steps">
    <form method="POST" action="{{ route('dk.installer.step.store', $step->key()) }}" enctype="multipart/form-data" class="space-y-5">
        @csrf
        @include('installer::partials.fields')
        @include('installer::partials.buttons')
    </form>
</x-installer::layout>

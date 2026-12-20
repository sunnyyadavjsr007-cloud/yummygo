{{-- A file picker that shows the chosen file name. Needs: $name, $label; optional $accept. --}}
<label class="pr-file" data-file data-empty="{{ $label }}">
    <i class="fas fa-cloud-arrow-up"></i>
    <span class="nm">{{ $label }}</span>
    <input type="file" name="{{ $name }}" accept="{{ $accept ?? '.pdf,.jpg,.jpeg,.png' }}">
</label>

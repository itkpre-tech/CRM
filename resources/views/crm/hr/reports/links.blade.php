<ul class="hr-reports-links">
  @foreach($entries as $entry)
    @php [, $name, $arabicName, $description, $arabicDescription, $icon, $url] = $entry; @endphp
    <li>
      @if($url === null)
        <button class="hr-reports-link" type="button" command="show-modal" commandfor="{{ $entry[7] }}" aria-haspopup="dialog" aria-controls="{{ $entry[7] }}">
      @else
        <a class="hr-reports-link" href="{{ $url }}">
      @endif
        <span class="hr-reports-link-icon">
          <svg aria-hidden="true"><use href="#kp-ico-{{ $icon }}"/></svg>
        </span>
        <span class="hr-reports-link-copy">
          <strong>{{ $t($name, $arabicName) }}</strong>
          <small>{{ $t($description, $arabicDescription) }}</small>
        </span>
        <svg class="hr-reports-chevron" aria-hidden="true"><use href="#kp-ico-chevron"/></svg>
      @if($url === null)
        </button>
      @else
        </a>
      @endif
    </li>
  @endforeach
</ul>

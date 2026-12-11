@php $isCurrent = $currentSection && $currentSection['key'] === $section['key']; @endphp
                    <button type="button" class="department-nav-trigger {{ $isCurrent ? 'is-current' : '' }}" title="{{ $navDescription('section:'.$section['key']) }}" data-nav-trigger="{{ $section['key'] }}" aria-controls="nav-panel-{{ $section['key'] }}" aria-expanded="{{ $isCurrent ? 'true' : 'false' }}">
                        <svg class="kp-ui-icon department-glyph" aria-hidden="true"><use href="#kp-ico-{{ $navIcons[$section['key']] ?? 'layers' }}"/></svg><span>{{ $navLabel('section:'.$section['key'],$T($section['name'], $section['ar'])) }}</span>
                    </button>

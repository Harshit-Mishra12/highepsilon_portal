@php
    $current = $pager->currentPage(); $last = $pager->lastPage();
    $pages = collect([1, $last])->merge(range(max(1, $current - 2), min($last, $current + 2)))->unique()->sort()->values();
@endphp
@if($pager->total() > 0)
<nav class="pager" aria-label="Pagination">
  <span class="pager-info">Showing {{ $pager->firstItem() }}–{{ $pager->lastItem() }} of {{ $pager->total() }}</span>
  @if($last > 1)
  <span class="pager-links">
    @if($pager->onFirstPage())<span class="pager-btn disabled" aria-disabled="true">‹ Previous</span>@else<a class="pager-btn" rel="prev" href="{{ $pager->url($current - 1) }}">‹ Previous</a>@endif
    @php($previous = 0)
    @foreach($pages as $page)
      @if($page - $previous > 1)<span class="pager-gap" aria-hidden="true">…</span>@endif
      @if($page === $current)<span class="pager-btn active" aria-current="page">{{ $page }}</span>@else<a class="pager-btn" href="{{ $pager->url($page) }}" aria-label="Page {{ $page }}">{{ $page }}</a>@endif
      @php($previous = $page)
    @endforeach
    @if($pager->hasMorePages())<a class="pager-btn" rel="next" href="{{ $pager->url($current + 1) }}">Next ›</a>@else<span class="pager-btn disabled" aria-disabled="true">Next ›</span>@endif
  </span>
  @endif
</nav>
@endif

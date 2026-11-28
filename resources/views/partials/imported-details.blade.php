{{-- Custom field values and extra imported fields for a client or job. --}}
@php($values = $record->customFieldValues ?? collect())
@if($values->isNotEmpty() || ! empty($record->details))
    <section class="panel padded">
        <h2>{{ $title ?? 'More details' }}</h2>
        <dl class="details-list">
            @foreach($values->sortBy(fn ($value) => $value->field?->name) as $value)
                @if($value->field)<div><dt>{{ $value->field->name }}</dt><dd style="white-space:pre-wrap">{{ $value->value }}</dd></div>@endif
            @endforeach
            @foreach($record->details ?? [] as $label => $detail)
                <div><dt>{{ $label }}</dt><dd style="white-space:pre-wrap">{{ $detail }}</dd></div>
            @endforeach
        </dl>
    </section>
@endif

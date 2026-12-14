<div class="fields">
    <label>Session type
        <select name="service" required>
            @foreach ($types as $id => $type)
                <option value="{{ $id }}" data-price="{{ $type['price'] }}" data-minutes="{{ $type['minutes'] }}" data-quantity="{{ $type['quantity'] }}" @selected(($slot['service'] ?? null) === $id)>{{ $type['name'] }}</option>
            @endforeach
        </select>
    </label>
    @if ($isTemplate)
        <label>Day
            <select name="weekday" required>
                @foreach ([5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'] as $number => $name)
                    <option value="{{ $number }}" @selected(($slot['day'] ?? 5) === $number)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
    @endif
    <label>Start time <input name="time" type="time" required value="{{ $slot['time'] ?? '' }}"></label>
    <label>Minutes <input name="minutes" type="number" placeholder="Use default" min="15" max="480" value="{{ $slot['minutes'] ?? '' }}"></label>
    <label>Price (£) <input name="price" type="number" placeholder="Use default" min="0.30" max="10000" step="0.01" value="{{ isset($slot['price']) ? number_format($slot['price'] / 100, 2, '.', '') : '' }}"></label>
    <label>Tickets <input name="quantity" type="number" placeholder="Use default" min="1" max="500" value="{{ $slot['quantity'] ?? '' }}"></label>
</div>
<p class="muted">Leave minutes, price or tickets blank to use the published default for this type.</p>

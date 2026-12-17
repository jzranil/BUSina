<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Customer changing the seats of a pending reservation.
 * Input: passengers[0][seat_number], passengers[0][passenger_name], ... (same count as booked)
 */
class ChangeSeatsRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Owner only, pending only, trip still open (ReservationPolicy::changeSeats)
        return $this->user()->can('changeSeats', $this->route('reservation'));
    }

    public function rules(): array
    {
        $reservation = $this->route('reservation');
        $capacity = $reservation->schedule->bus->seating_capacity;

        return [
            'passengers' => ['required', 'array', 'size:'.$reservation->passenger_count],
            'passengers.*.seat_number' => ['required', 'integer', 'min:1', 'max:'.$capacity, 'distinct'],
            'passengers.*.passenger_name' => ['required', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        $count = $this->route('reservation')->passenger_count;

        return [
            'passengers.required' => "Choose {$count} seat(s).",
            'passengers.size' => "Choose exactly {$count} seat(s), one for each passenger.",
            'passengers.*.seat_number.distinct' => 'Each passenger needs a different seat.',
            'passengers.*.seat_number.max' => 'That seat does not exist on this bus.',
        ];
    }

    public function attributes(): array
    {
        return [
            'passengers.*.seat_number' => 'seat number',
            'passengers.*.passenger_name' => 'passenger name',
        ];
    }
}

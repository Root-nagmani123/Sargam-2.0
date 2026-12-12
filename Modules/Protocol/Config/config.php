<?php

return [
    'name' => 'Protocol',

    /*
    |--------------------------------------------------------------------------
    | Request Types
    |--------------------------------------------------------------------------
    | Maps the request_type value stored on protocol_requests to a human
    | label and the Eloquent model that holds the type-specific fields.
    */
    'request_types' => [
        'guesthouse' => [
            'label' => 'Guest House',
            'model' => \Modules\Protocol\Entities\GuestHouseRequest::class,
            'route_segment' => 'guest-house',
        ],
        'vehicle' => [
            'label' => 'Vehicle',
            'model' => \Modules\Protocol\Entities\VehiclePassRequest::class,
            'route_segment' => 'vehicle-pass',
        ],
        'ticket' => [
            'label' => 'Ticket',
            'model' => \Modules\Protocol\Entities\TicketRequest::class,
            'route_segment' => 'ticket',
        ],
    ],

    'ticket_classes' => [
        'Air' => ['Economy', 'Premium Economy', 'Business Class', 'First Class'],
        'Rail' => [
            'General (Unreserved)',
            'Second Sitting (2S)',
            'Sleeper (SL)',
            'AC Chair Car (CC)',
            'AC 3 Tier (3A)',
            'AC 3 Economy (3E)',
            'AC 2 Tier (2A)',
            'AC First Class (1A)',
            'Executive Chair Car (EC)',
            'First Class (FC)',
        ],
        'Bus' => ['Ordinary', 'Seater', 'Semi-Sleeper', 'Sleeper', 'AC Seater', 'AC Sleeper', 'AC Luxury'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Status Lifecycle
    |--------------------------------------------------------------------------
    | pending      -> raised by employee, awaiting Protocol Staff action
    | recommended  -> Protocol Staff forwarded to a manager/staff for final call
    | approved     -> final approval given (either directly by Protocol Staff
    |                 or by the recommended manager)
    | rejected     -> final rejection (only possible at the manager stage)
    */
    'statuses' => [
        'pending' => 'Pending',
        'recommended' => 'Recommended',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ],

    /*
    |--------------------------------------------------------------------------
    | Roles (Spatie permission role names)
    |--------------------------------------------------------------------------
    | Adjust these to match the role names already used in the host
    | application. The module only checks role names — it does not create
    | them; run the seeder or create them via your existing role management.
    */
    'roles' => [
        'employee' => 'employee',
        'protocol_staff' => 'Protocol Staff',
        'manager' => 'protocol-manager',
        'admin' => 'protocol-admin',
    ],

    /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    */
    'per_page' => 15,
];

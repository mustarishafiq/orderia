<?php

return [
    'required' => 'Fill in the :attribute.',
    'required_with' => 'Fill in the :attribute.',
    'email' => 'This e-mail is not valid.',
    'unique' => 'This :attribute is already used.',
    'regex' => 'This :attribute is not valid.',
    'in' => 'This :attribute is not a valid choice.',
    'integer' => 'The :attribute must be a number.',
    'numeric' => 'The :attribute must be a number.',
    'digits_between' => 'The :attribute must be :min to :max digits.',
    'string' => 'This :attribute is not valid.',
    'date_format' => 'This :attribute is not valid.',
    'after_or_equal' => 'The :attribute cannot be before the start date or today.',
    'before_or_equal' => 'The :attribute is too far away.',
    'mimes' => 'Use a JPG, PNG or WebP photo.',
    'dimensions' => 'This photo is too large.',
    'file' => 'The photo could not be uploaded.',
    'uploaded' => 'The photo could not be uploaded. Try a smaller one.',
    'min' => ['string' => 'The :attribute must be at least :min characters.', 'numeric' => 'The :attribute must be at least :min.'],
    'max' => ['string' => 'The :attribute is too long.', 'numeric' => 'The :attribute can be at most :max.', 'file' => 'This photo is too large.'],
    'between' => ['numeric' => 'This :attribute is not valid.'],
    'attributes' => [
        'email' => 'e-mail', 'current' => 'current password', 'team' => 'company name', 'phone' => 'phone number', 'pin' => 'PIN', 'count' => 'number of units',
        'due' => 'return date', 'from' => 'start date', 'to' => 'end date', 'note' => 'note', 'body' => 'comment', 'kind' => 'type', 'lat' => 'location', 'lng' => 'location',
        'user' => 'borrower', 'days' => 'return date',
    ],
];

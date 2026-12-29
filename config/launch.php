<?php

// Planning estimates in USD. A campaign requires a separate written quote.
return [
    'formats' => [
        'ready' => ['label' => 'Ready to share', 'description' => 'Use your own demo or post.', 'price' => 0, 'service' => 'sponsored-x-posts'],
        'thread' => ['label' => 'Product thread', 'description' => 'Turn one workflow into a thread.', 'price' => 500, 'service' => 'x-threads'],
        'demo' => ['label' => 'Creator demo', 'description' => 'Have a creator film a walkthrough.', 'price' => 1200, 'service' => 'launch-campaigns'],
    ],
    'creators' => [1, 3, 5, 10, 15, 20],
    'per_creator' => 500,
    'monthly_discount_percent' => 10,
    'timelines' => [
        'standard' => ['label' => 'Standard', 'description' => 'Plan for two weeks', 'price' => 0],
        'priority' => ['label' => 'Priority', 'description' => 'Target one week', 'price' => 600],
    ],
];

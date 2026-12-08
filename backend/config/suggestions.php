<?php

return [
    'examples' => [
        [
            'id' => 'example-lake-zurich',
            'title' => 'Lake Zurich tempo ride',
            'start_name' => 'Bürkliplatz, Zürich',
            'end_name' => 'Rapperswil railway station',
            'start' => [47.3663, 8.5414],
            'end' => [47.2266, 8.8184],
            'distance' => [32, 48, 0],
            'difficulty' => ['beginner' => 'beginner', 'intermediate' => 'intermediate', 'advanced' => 'advanced'],
            'surface' => 'Paved lakeside roads',
        ],
        [
            'id' => 'example-limmat-flow',
            'title' => 'Limmat riverside flow',
            'start_name' => 'Zürich Hauptbahnhof',
            'end_name' => 'Baden railway station',
            'start' => [47.3782, 8.5402],
            'end' => [47.4763, 8.3078],
            'distance' => [22, 35, 0],
            'difficulty' => ['beginner' => 'beginner', 'intermediate' => 'beginner', 'advanced' => 'intermediate'],
            'surface' => 'Mixed cycleway and quiet roads',
        ],
        [
            'id' => 'example-uetliberg',
            'title' => 'Uetliberg climbing session',
            'start_name' => 'Zürich Enge',
            'end_name' => 'Uetliberg station',
            'start' => [47.3642, 8.5311],
            'end' => [47.3519, 8.4870],
            'distance' => [14, 26, -8],
            'difficulty' => ['beginner' => 'advanced', 'intermediate' => 'advanced', 'advanced' => 'advanced'],
            'surface' => 'Steep road and compact gravel',
        ],
    ],
];

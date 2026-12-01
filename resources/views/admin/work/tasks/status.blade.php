{{ match ($task->status) {
    'backlog' => 'Backlog',
    'todo' => 'To do',
    'in_progress' => 'In progress',
    default => 'Unavailable',
} }}

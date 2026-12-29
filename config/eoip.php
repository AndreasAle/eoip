<?php

/*
| Permission matrix EOIP. Dicek di backend lewat Gate (lihat AppServiceProvider)
| dan dibagikan ke frontend hanya untuk menyembunyikan menu.
*/

$read = ['dashboard.view', 'sales.view', 'inventory.view', 'workforce.view', 'operations.view', 'reports.view', 'reports.generate', 'masterdata.view'];

return [
    'company' => 'PT Sentra Ritel Nusantara',
    'company_note' => 'Perusahaan fiktif — seluruh data sintetis',

    // Asumsi penghematan waktu yang terdokumentasi (menit kerja manual per baris yang tidak lagi direkap manual).
    'time_saving' => [
        'minutes_per_imported_row' => 0.5,
        'minutes_per_generated_report' => 45,
        'minutes_per_workflow_action' => 5,
        'note' => 'Asumsi: rekap manual 30 detik per baris, 45 menit per laporan, 5 menit per tindak lanjut yang otomatis.',
    ],

    'import' => [
        'max_rows' => 20000,
        'achievement_alert_threshold' => 80,
    ],

    'roles' => [
        'super_admin' => ['label' => 'Super Administrator', 'scope' => 'all', 'permissions' => ['*']],
        'it_admin' => ['label' => 'IT Administrator', 'scope' => 'all', 'permissions' => [...$read, 'imports.manage', 'imports.dataset.*', 'sources.manage', 'masterdata.manage', 'workflows.view', 'workflows.manage', 'audit.view', 'admin.users', 'admin.settings', 'operations.manage']],
        'director' => ['label' => 'Director', 'scope' => 'all', 'permissions' => [...$read, 'workflows.view', 'approvals.decide', 'audit.view']],
        'regional_manager' => ['label' => 'Regional Manager', 'scope' => 'region', 'permissions' => [...$read, 'workflows.view', 'approvals.decide']],
        'area_manager' => ['label' => 'Area Manager', 'scope' => 'area', 'permissions' => [...$read, 'imports.manage', 'imports.dataset.*', 'workflows.view', 'approvals.decide', 'operations.manage']],
        'management_trainee' => ['label' => 'Management Trainee', 'scope' => 'all', 'permissions' => [...$read, 'imports.manage', 'imports.dataset.*', 'workflows.view', 'approvals.submit']],
        'finance_officer' => ['label' => 'Finance Officer', 'scope' => 'all', 'permissions' => [...$read, 'imports.manage', 'imports.dataset.sales', 'imports.dataset.targets', 'approvals.submit']],
        'hr_officer' => ['label' => 'HR Officer', 'scope' => 'all', 'permissions' => [...$read, 'imports.manage', 'imports.dataset.attendance', 'masterdata.employees', 'approvals.submit']],
        'operations_officer' => ['label' => 'Operations Officer', 'scope' => 'all', 'permissions' => [...$read, 'imports.manage', 'imports.dataset.inventory', 'imports.dataset.audit', 'workflows.view', 'operations.manage', 'approvals.submit']],
        'store_manager' => ['label' => 'Store Manager', 'scope' => 'store', 'permissions' => ['dashboard.view', 'sales.view', 'inventory.view', 'workforce.view', 'operations.view', 'reports.view', 'reports.generate', 'imports.manage', 'imports.dataset.*', 'operations.manage', 'approvals.submit']],
        'auditor' => ['label' => 'Auditor', 'scope' => 'all', 'permissions' => [...$read, 'workflows.view', 'audit.view']],
    ],
];

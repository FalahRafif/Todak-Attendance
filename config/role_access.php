<?php

use App\Enums\RoleName;

return [
    'roles' => [
        'internal' => [RoleName::Admin->value, RoleName::Hrd->value, RoleName::Employee->value],
        'admin_only' => [RoleName::Admin->value],
    ],

    'route_prefix_by_role' => [
        RoleName::Admin->value => 'admin',
        RoleName::Hrd->value => 'hrd',
        RoleName::Employee->value => 'employee',
    ],

    'dashboard_route_by_role' => [
        RoleName::Admin->value => 'admin.dashboard',
        RoleName::Hrd->value => 'hrd.dashboard',
        RoleName::Employee->value => 'employee.dashboard',
    ],

    'panel_title_by_prefix' => [
        'admin' => 'Admin',
        'hrd' => 'HRD',
    ],

    'guest' => [
        'menu' => [],
        'cta' => null,
    ],

    'menu' => [
        [
            'section' => 'Overview',
            'items' => [
                ['label' => 'Dashboard', 'route_name' => 'dashboard', 'active' => ['dashboard'], 'roles' => [RoleName::Admin->value, RoleName::Hrd->value, RoleName::Employee->value]],
            ],
        ],
        [
            'section' => 'Master Data',
            'items' => [
                ['label' => 'Departments', 'route_name' => 'departments', 'active' => ['departments*'], 'roles' => [RoleName::Admin->value]],
                ['label' => 'Positions', 'route_name' => 'positions', 'active' => ['positions*'], 'roles' => [RoleName::Admin->value]],
                ['label' => 'Work Locations', 'route_name' => 'work-locations', 'active' => ['work-locations*'], 'roles' => [RoleName::Admin->value]],
                ['label' => 'Shifts', 'route_name' => 'shifts', 'active' => ['shifts*'], 'roles' => [RoleName::Admin->value]],
                ['label' => 'Holidays', 'route_name' => 'holidays', 'active' => ['holidays*'], 'roles' => [RoleName::Admin->value]],
            ],
        ],
        [
            'section' => 'Employee Management',
            'items' => [
                ['label' => 'Employees', 'route_name' => 'employees', 'active' => ['employees*'], 'roles' => [RoleName::Admin->value]],
            ],
        ],
        [
            'section' => 'System',
            'items' => [
                ['label' => 'Parameter Aplikasi', 'route_name' => 'application-parameters', 'active' => ['application-parameters*'], 'roles' => [RoleName::Admin->value]],
            ],
        ],
        [
            'section' => 'Monitoring Absensi',
            'items' => [
                ['label' => 'Absensi Harian', 'route_name' => 'attendances', 'active' => ['attendances'], 'roles' => [RoleName::Hrd->value]],
                ['label' => 'Activity Calendar', 'route_name' => 'activity-calendar', 'active' => ['activity-calendar'], 'roles' => [RoleName::Hrd->value]],
                ['label' => 'Belum Absen Masuk', 'route_name' => 'attendances.not-checked-in', 'active' => ['attendances.not-checked-in'], 'roles' => [RoleName::Hrd->value]],
                ['label' => 'Belum Absen Keluar', 'route_name' => 'attendances.incomplete', 'active' => ['attendances.incomplete'], 'roles' => [RoleName::Hrd->value]],
                ['label' => 'Terlambat', 'route_name' => 'attendances.late', 'active' => ['attendances.late'], 'roles' => [RoleName::Hrd->value]],
                ['label' => 'Diluar Radius', 'route_name' => 'attendances.outside-radius', 'active' => ['attendances.outside-radius'], 'roles' => [RoleName::Hrd->value]],
            ],
        ],
        [
            'section' => 'Approval',
            'items' => [
                ['label' => 'Pengajuan Karyawan', 'route_name' => 'leave-requests', 'active' => ['leave-requests*'], 'roles' => [RoleName::Hrd->value]],
                ['label' => 'Pengajuan Absensi Karyawan', 'route_name' => 'attendance-corrections', 'active' => ['attendance-corrections*'], 'roles' => [RoleName::Hrd->value]],
            ],
        ],
        [
            'section' => 'Reports',
            'items' => [
                ['label' => 'Laporan Kehadiran Harian', 'route_name' => 'reports.daily-attendance', 'active' => ['reports.daily-attendance*'], 'roles' => [RoleName::Hrd->value]],
                ['label' => 'Laporan Kehadiran Bulanan', 'route_name' => 'reports.monthly-attendance', 'active' => ['reports.monthly-attendance*'], 'roles' => [RoleName::Hrd->value]],
            ],
        ],
        [
            'section' => 'Penilaian Kedisiplinan',
            'items' => [
                ['label' => 'Peringkat Kedisiplinan (SAW)', 'route_name' => 'saw.ranking', 'active' => ['saw.ranking*'], 'roles' => [RoleName::Hrd->value]],
                ['label' => 'Kriteria dan Bobot SAW', 'route_name' => 'saw.criteria', 'active' => ['saw.criteria*'], 'roles' => [RoleName::Hrd->value]],
                ['label' => 'Impor Absensi Fingerprint', 'route_name' => 'attendance-imports', 'active' => ['attendance-imports*'], 'roles' => [RoleName::Hrd->value]],
            ],
        ],
        [
            'section' => 'HR Data',
            'items' => [
                // ['label' => 'Employee Schedules', 'route_name' => 'employee-schedules', 'active' => ['employee-schedules*'], 'roles' => [RoleName::Hrd->value]],
                ['label' => 'Manage Cuti Karyawan', 'route_name' => 'leave-balances', 'active' => ['leave-balances*'], 'roles' => [RoleName::Hrd->value]],
            ],
        ],
        [
            'section' => 'Employee Portal',
            'items' => [
                ['label' => 'Absensi Hari Ini', 'route_name' => 'attendance', 'active' => ['attendance'], 'roles' => [RoleName::Employee->value]],
                ['label' => 'Kalender Absensi', 'route_name' => 'attendance.calendar', 'active' => ['attendance.calendar*'], 'roles' => [RoleName::Employee->value]],
                ['label' => 'Riwayat Absensi', 'route_name' => 'attendance.history', 'active' => ['attendance.history*'], 'roles' => [RoleName::Employee->value]],
                ['label' => 'Pengajuan Izin', 'route_name' => 'leave-requests', 'active' => ['leave-requests*'], 'roles' => [RoleName::Employee->value]],
                ['label' => 'Pengajuan Perubahan Absensi', 'route_name' => 'attendance-corrections', 'active' => ['attendance-corrections*'], 'roles' => [RoleName::Employee->value]],
                ['label' => 'Profile', 'route_name' => 'profile', 'active' => ['profile'], 'roles' => [RoleName::Employee->value]],
            ],
        ],
    ],
];

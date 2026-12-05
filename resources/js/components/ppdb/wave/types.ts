export type WaveSession = {
    id: number;
    starts_at: string;
    ends_at: string;
    capacity: number | null;
    booked_count: number;
    is_active: boolean;
};

export type WaveRequirement = {
    key: string;
    label: string;
    type: 'text' | 'file';
    is_required: boolean;
    help_text: string | null;
};

export type PublicStatus = 'open' | 'upcoming' | 'ended' | 'full' | 'closed';

export type WaveDetail = {
    id: number;
    unit_id: number;
    unit: string;
    academic_year_id: number;
    academic_year: string;
    name: string;
    quota: number;
    form_fee: number;
    flow: 'legacy' | 'staged';
    selection_booking_deadline: string | null;
    entrance_fee: number | null;
    entrance_fee_male: number | null;
    spp_fee_type_id: number | null;
    spp_amount: number | null;
    /** Awal bulan pertama tahun ajaran (`YYYY-MM-DD`), periode SPP daftar ulang. */
    spp_period: string | null;
    entrance_components: Record<
        'L' | 'P',
        { name: string; amount: number }[]
    > | null;
    entrance_fee_female: number | null;
    requirement_preset: WaveRequirement[];
    requirement_definitions: WaveRequirement[];
    min_age_months: number | null;
    max_age_months: number | null;
    requirements: string | null;
    is_active: boolean;
    opens_on: string | null;
    closes_on: string | null;
    verification_deadline: string | null;
    test_schedule: string | null;
    announcement_on: string | null;
    contact: string | null;
    reregistration_deadline: string | null;
    reregistration_final_on: string | null;
    announced_at: string | null;
    public_status: PublicStatus;
    applicants_count: number;
    passed_count: number;
    pending_count: number;
    sessions: WaveSession[];
    announcements: {
        id: number;
        title: string;
        body: string;
        published_at: string;
    }[];
};

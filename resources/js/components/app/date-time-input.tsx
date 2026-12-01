import { DateInput } from '@/components/app/date-input';
import { TimeInput } from '@/components/app/time-input';

type DateTimeInputProps = {
    id: string;
    /** Nilai `YYYY-MM-DDTHH:MM` (bentuk sama dengan `datetime-local`), atau kosong. */
    value: string;
    onChange: (value: string) => void;
    'aria-invalid'?: boolean;
};

/**
 * Tanggal `dd/mm/yyyy` + jam `HH.MM` tanpa bergantung locale browser (pengganti
 * `<input type="datetime-local">`, yang tampil mm/dd + AM/PM di browser berbahasa Inggris).
 */
export function DateTimeInput({
    id,
    value,
    onChange,
    ...aria
}: DateTimeInputProps) {
    const [date = '', time = ''] = value.split('T');
    const emit = (nextDate: string, nextTime: string): void =>
        onChange(
            nextDate === '' && nextTime === '' ? '' : `${nextDate}T${nextTime}`,
        );

    return (
        <div className="grid grid-cols-[1fr_5.5rem] gap-2">
            <DateInput
                id={id}
                value={date}
                onChange={(e) => emit(e.target.value, time)}
                {...aria}
            />
            <TimeInput
                id={`${id}-time`}
                aria-label="Jam"
                value={time.slice(0, 5)}
                onChange={(t) => emit(date, t)}
                {...aria}
            />
        </div>
    );
}

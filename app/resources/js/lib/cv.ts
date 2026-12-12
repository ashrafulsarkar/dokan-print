/** CV builder data (Phase 5); the server validates the same shape (CvRequest). */
export interface CvData {
    template: 'classic' | 'modern' | 'compact';
    language: 'bn' | 'en';
    name: string;
    title: string;
    phone: string;
    email: string;
    address: string;
    permanent_address: string;
    father: string;
    mother: string;
    dob: string;
    nid: string;
    gender: string;
    religion: string;
    marital: string;
    nationality: string;
    objective: string;
    skills: string;
    languages: string;
    education: {
        exam: string;
        institute: string;
        board: string;
        year: string;
        result: string;
    }[];
    experience: {
        title: string;
        org: string;
        from: string;
        to: string;
        details: string;
    }[];
    references: { name: string; details: string }[];
}

export function emptyCv(language: 'bn' | 'en'): CvData {
    return {
        template: 'classic',
        language,
        name: '',
        title: '',
        phone: '',
        email: '',
        address: '',
        permanent_address: '',
        father: '',
        mother: '',
        dob: '',
        nid: '',
        gender: '',
        religion: '',
        marital: '',
        nationality: language === 'bn' ? 'বাংলাদেশি' : 'Bangladeshi',
        objective: '',
        skills: '',
        languages: '',
        education: [
            { exam: '', institute: '', board: '', year: '', result: '' },
        ],
        experience: [],
        references: [],
    };
}

/** The multipart body both endpoints take: the fields as JSON, plus the photo. */
export function cvFormData(
    cv: CvData,
    photo: File | null,
    extra: Record<string, string | number | null> = {},
): FormData {
    const body = new FormData();
    body.append('cv', JSON.stringify(cv));

    if (photo) {
        body.append('photo', photo);
    }

    for (const [k, v] of Object.entries(extra)) {
        if (v !== null && v !== '') {
            body.append(k, String(v));
        }
    }

    return body;
}

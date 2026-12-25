<?php

namespace App\Enums;

enum PremisesType: string
{
    use HasOptions;

    case PrivatePractice = 'private_practice';
    case MedicalRooms = 'medical_rooms';
    case Clinic = 'clinic';
    case Hospital = 'hospital';
    case WellnessCentre = 'wellness_centre';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::PrivatePractice => 'Private practice',
            self::MedicalRooms => 'Medical rooms',
            self::Clinic => 'Clinic',
            self::Hospital => 'Hospital',
            self::WellnessCentre => 'Wellness centre',
            self::Other => 'Other professional premises',
        };
    }
}

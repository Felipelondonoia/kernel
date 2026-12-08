<?php

namespace App\Enums;

enum InstitutionType: string
{
    case School = 'school';
    case HigherEducation = 'higher_education';
    case Other = 'other';
}

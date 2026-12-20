<?php

namespace App\Library;

enum LoanStatus: string
{
    case Ongoing = 'ongoing';
    case Overdue = 'overdue';
    case Returned = 'returned';
}

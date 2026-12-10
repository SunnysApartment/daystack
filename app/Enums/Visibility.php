<?php

namespace App\Enums;

enum Visibility: string
{
    case Private = 'private';
    case Friends = 'friends';
    case Public = 'public';
}

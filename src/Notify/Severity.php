<?php

namespace Hgabka\NotificationBundle\Notify;

enum Severity: int
{
    case Info = 1;
    case Warning = 2;
    case Error = 3;
}

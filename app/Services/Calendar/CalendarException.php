<?php

namespace App\Services\Calendar;

use RuntimeException;

/** A calendar that could not be read, with a message fit to show the person who linked it. */
class CalendarException extends RuntimeException {}

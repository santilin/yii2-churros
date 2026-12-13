<?php

namespace santilin\churros\helpers;

use Yii;

class YADTC extends \DateTime
{
	const SQL_DATE_FORMAT = 'Y-m-d';
	const SQL_DATETIME_FORMAT = 'Y-m-d H:i:s';
	const SQL_TIME_FORMAT = 'H:i:s';

	const NOW = '\\app\\lib\\YADTC::NOW';

	#[\ReturnTypeWillChange]
    static public function createFromFormat($format, $time, ?\DateTimeZone $timezone = null): ?YADTC
    {
        $ext_dt = new self;
        $parent_dt = parent::createFromFormat($format, $time, $timezone);

        if (!$parent_dt) {
            return null;
        }

        $ext_dt->setTimestamp($parent_dt->getTimestamp());
        return $ext_dt;
    }

	/**
	 * Tries to create a DateTime from any variable type without having to specify the format.
	 * If the date is incorrect or ambiguous, it throws an exception.
	 */
	static public function fromString($datetime, $format = null, ?\DateTimeZone $timezone = null): ?YADTC
	{
		if ($datetime === null || $datetime instanceof YADTC) {
			return $datetime;
		}
		if (($datetime instanceof \DateTime)) {
			$f = new self;
			$f->setTimestamp( $datetime->getTimestamp() );
			$f->setTimezone( $datetime->getTimezone() );
			return $f;
		}
		if (is_string($datetime) && $datetime === '') {
			return null;
		}
		if (is_int($datetime)) {
			return new YADTC($datetime, $timezone);
		}
		if ($format !== null && is_string($datetime)) {
			$dt = self::createFromFormat($format, $datetime, $timezone);
			if ($dt !== false) {
				if (strpos(static::guessTypeFromFormat($format), "time") === FALSE) {
					$dt->setTime(0,0,0);
				}
				return $dt;
			}
		}
		$sdate = trim((string)$datetime);
		$variations = [
			'^([0-9]{4})/[0-9]{2}/[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$' => 'Y/m/d H:i:s',
			'^([0-9]{4})-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$' => 'Y-m-d H:i:s',
			'^([0-9]{1,2})/[0-9]{1,2}/[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$' => '!d/m/y H:i:s', // form
			'^([0-9]{4})/[0-9]{2}/[0-9]{2} [0-9]{2}:[0-9]{2}$' => 'Y/m/d H:i',
			'^([0-9]{4})-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}$' => 'Y-m-d H:i',
			'^([0-9]{1,2})/[0-9]{1,2}/[0-9]{2} [0-9]{2}:[0-9]{2}$' => '!d/m/y H:i', // '^([0-9]{4})/[0-9]{2}/[0-9]{2}$' => '!Y/m/d', // tests
			'^([0-9]{4})-[0-9]{2}-[0-9]{2}$' => '!Y-m-d', // tests
			'^([0-9]{4})/[0-9]{2}/[0-9]{2}$' => '!Y/m/d', // tests
			'^([0-9]{1,2})/[0-9]{2}/[0-9]{4}$' => '!d/m/Y', // tests
			'^([0-9]{1,2})/[0-9]{1,2}/[0-9]{2}$' => '!d/m/y', // form
			'^([0-9]{1,2})-[0-9]{2}-[0-9]{4}$' => '!d-m-Y', // tests
			'^([0-9]{1,2})-[0-9]{1,2}-[0-9]{2}$' => '!d-m-y', // form
			'^[0-9]{2}:[0-9]{2}:[0-9]{2}$' => 'H:i:s',
			'^[0-9]{2}:[0-9]{2}$' => 'H:i',
		];
		foreach ($variations as $regexp => $format) {
			if (preg_match ('|' . $regexp . '|', $sdate)) {
				$datetime = self::createFromFormat($format, $sdate, $timezone);
				if ($datetime !== false) {
					if (!str_contains($format, 'H')) {
						$datetime->setTime(0,0,0);
					}
					return $datetime;
				}
			}
		}
 		throw new \Exception("Invalid format of date '" . strval($sdate) . "'");
	}

	static public function fromWeek(int $week, int $year, ?\DateTimeZone $timezone = null): YADTC
	{
		$date = new self("now", $timezone);
		$date->setISODate($year, $week);
		return $date;
	}

	/**
	 * Creates a YADTC from a SQL string.
	 * @param string|mixed $date
	 * @param bool $onlymysql Admit only msyql format
	 */
	static public function fromSQL(?string $date, bool $onlymysql = false): ?YADTC
	{
		if ($date === null) {
			return null;
		}
		$date_parts = explode('-', $date);
		if (intval($date_parts[1]) <= 12) {
			$ret = self::createFromFormat('Y-m-d H:i:s', $date);
			if (!$ret) {
				$ret = self::createFromFormat('!Y-m-d', $date);
				if (!$ret) {
					$ret = self::createFromFormat('Y-m-d H:i:s.v', $date);
				}
			}
			if ($ret!==false) {
				return $ret;
			} else if (!$onlymysql) {
				return self::fromString($date);
			}
		}
		throw new \Exception("La fecha " . print_r($date, true) . " no tiene formato sql");
	}

	/**
	 * Formats a date from SQL.
	 * Useful when the date may be null.
	 */
	static public function formatFromSQL($format, $date, $onlymysql = false)
	{
		$ret = self::fromSQL($date, $onlymysql);
		if ($ret) {
			return $ret->format($format);
		} else {
			return '';
		}
	}

	static public function today($modify = null, ?\DateTimeZone $timezone = null)
	{
		$dt = new \DateTime("now", $timezone);
		if ($modify !== null) {
			$dt->modify($modify);
		}
		$ts = $dt->getTimestamp();
        $ext_dt = new self;
		$ext_dt->setTimestamp($ts);
		$ext_dt->resetTime();
		return $ext_dt;
	}

	static public function now(string|\DateTimeZone|null $timezone = null)
	{
		if (is_string($timezone)) {
			$timezone = new \DateTimeZone($timezone);
		}
		$dt = new \DateTime("now", $timezone);
		return $dt;
	}

	static public function dateOrToday(int|string|\DateTime|YADTC|null $date = null,
									   ?\DateTimeZone $timezone = null): YADTC
	{
		if ($date instanceof YADTC) {
			return $date;
		}
		if ($date instanceof \DateTime) {
			$f = new YADTC();
			$f->setTimestamp( $date->getTimestamp() );
			$f->setTimezone( $date->getTimezone() );
			return $f;
		}
		if (!$date || (is_string($date) && trim($date) === '')) {
			return YADTC::today(null, $timezone);
		}
		if (is_int($date)) {
			return new self($date, $timezone);
		}
		return self::fromString($date, 'Y-m-d', $timezone);
	}

	public function year(): int
	{
		return intval($this->format('Y'));
	}
	public function month(): int
	{
		return intval($this->format('m'));
	}
	public function day(): int
	{
		return intval($this->format('d'));
	}
	public function week(): int
	{
		return intval($this->format('W'));
	}
	public function weekDay(): int
	{
		return intval($this->format('w'));
	}
	public function weekDayStartsMonday(): int
	{
		$d = intval($this->format('w'));
		if ($d === 0) { // sunday
			return 6;
		} else {
			return --$d;
		}
	}
	public function hour(): int
	{
		return intval($this->format('H'));
	}
	public function minute(): int
	{
		return intval($this->format('i'));
	}
	public function second(): int
	{
		return intval($this->format('s'));
	}
	public function hasTime(): bool
	{
		return $this->hour() !== 0 || $this->minute() !== 0 || $this->second() !== 0;
	}
	public function setYear($year)
	{
		$this->setDate($year, $this->month(), $this->day());
		return $this;
	}
	public function setMonth($month)
	{
		$this->setDate($this->year(), $month, $this->day());
		return $this;
	}
	public function setDay($day)
	{
		$this->setDate( $this->year(), $this->month(), $day);
		return $this;
	}
	public function __toString()
	{
		return $this->format('Y-m-d');
	}

	public function moveToWeekStart(): YADTC
	{
		return $this->modify('monday this week');
	}

	public function moveToWeekEnd(): YADTC
	{
		return $this->modify('sunday this week');
	}

	public function lastDayOfMonth(?int $month = null, ?int $year = null): int
	{
		if ($month === null) {
			$month = $this->month();
		}
		if ($year === null) {
			$year = $this->year();
		}
		return ($month === 2 ? ($year % 4 ? 28 : ($year % 100 ? 29 : ($year % 400 ? 28 : 29))) : (($month - 1) % 7 % 2 ? 30 : 31));
	}
	public function isLeap($year = null): bool
	{
		if ($year === null) {
				$year = $this->year();
		}
		return ((($year % 4) === 0) && ((($year % 100) !== 0) || (($year % 400) === 0)));
	}
	public function eq($other): bool
	{
		if (!$other instanceof \DateTime && !$other instanceof YADTC) {
			$other = static::fromString($other);
		}
		return $this->getTimestamp() === $other->getTimestamp();
	}
	public function neq($other): bool
	{
		if (!$other instanceof \DateTime && !$other instanceof YADTC) {
			$other = static::fromString($other);
		}
		return $this->getTimestamp() !== $other->getTimestamp();
	}
	public function lt($other): bool
	{
		if (!$other instanceof \DateTime && !$other instanceof YADTC) {
			$other = static::fromString($other);
		}
		return $this->getTimestamp() < $other->getTimestamp();
	}
	public function lte($other): bool
	{
		if (!$other instanceof \DateTime && !$other instanceof YADTC) {
			$other = static::fromString($other);
		}
		return $this->getTimestamp() <= $other->getTimestamp();
	}
	public function gt($other): bool
	{
		if (!$other instanceof \DateTime && !$other instanceof YADTC) {
			$other = static::fromString($other);
		}
		return $this->getTimestamp() > $other->getTimestamp();
	}
	public function gte($other): bool
	{
		if (!$other instanceof \DateTime && !$other instanceof YADTC) {
			$other = static::fromString($other);
		}
		return $this->getTimestamp() >= $other->getTimestamp();
	}
	public function betweenOnlyDates($d1, $d2): bool
	{
		$d = clone $this;
		$d->setTime(0,0);
		$cd1 = clone $d1;
		$cd1->setTime(0,0);
		$cd2 = clone $d2;
		$cd2->setTime(0,0);
		return $d->getTimestamp() >= $cd1->getTimeStamp()
			&& $d->getTimestamp() <= $cd2->getTimeStamp();
	}
	public function between($d1, $d2): bool
	{
		return $this->getTimestamp() >= $d1->getTimeStamp()
			&& $this->getTimestamp() <= $d2->getTimeStamp();
	}
	public function diff($other, $absolute = false): \DateInterval
	{
        if ($other instanceof YADTC) {
            $t = $other->getTimeStamp();
            $other = new \DateTime();
            $other->setTimestamp($t);
		} else if (!$other instanceof \DateTime) {
			$other = self::fromString($other);
		}
		return parent::diff($other, $absolute);
	}
	public function formatCepaimForm(): string
	{
		return $this->format('d/m/y');
	}
	public function formatSQLDate(): string
	{
		return $this->format('Y-m-d');
	}
	public function formatSQLDateTime(): string
	{
		return $this->format('Y-m-d H:i:s');
	}

	static public function onlyDateStr($date): string
	{
        return substr(strval($date),0,10);
	}

	/**
	* Convert date/time format between `date()` and `strftime()`
	*
	* Timezone conversion is done for Unix. Windows users must exchange %z and %Z.
	*
	* Unsupported date formats : S, n, t, L, B, G, u, e, I, P, Z, c, r
	* Unsupported strftime formats : %U, %W, %C, %g, %r, %R, %T, %X, %c, %D, %F, %x
	*
	* @example Convert `%A, %B %e, %Y, %l:%M %P` to `l, F j, Y, g:i a`, and vice versa for "Saturday, March 10, 2001, 5:16 pm"
	* @link http://php.net/manual/en/function.strftime.php#96424
	*
	* @param string $format The format to parse.
	* @param string $syntax The format's syntax. Either 'strf' for `strtime()` or 'date' for `date()`.
	* @return bool|string Returns a string formatted according $syntax using the given $format or `false`.
	*/
	static private function date_format_to( $format, $syntax )
	{
		// http://php.net/manual/en/function.strftime.php
		$strf_syntax = [
			// Day - no strf eq : S (created one called %O)
			'%O', '%d', '%a', '%e', '%A', '%u', '%w', '%j',
			// Week - no date eq : %U, %W
			'%V',
			// Month - no strf eq : n, t
			'%B', '%m', '%b', '%-m',
			// Year - no strf eq : L; no date eq : %C, %g
			'%G', '%Y', '%y',
			// Time - no strf eq : B, G, u; no date eq : %r, %R, %T, %X
			'%P', '%p', '%l', '%I', '%H', '%M', '%S',
			// Timezone - no strf eq : e, I, P, Z
			'%z', '%Z',
			// Full Date / Time - no strf eq : c, r; no date eq : %c, %D, %F, %x
			'%s'
		];

		// http://php.net/manual/en/function.date.php
		$date_syntax = [
			'S', 'd', 'D', 'j', 'l', 'N', 'w', 'z',
			'W',
			'F', 'm', 'M', 'n',
			'o', 'Y', 'y',
			'a', 'A', 'g', 'h', 'H', 'i', 's',
			'O', 'T',
			'U'
		];

		switch ( $syntax) {
			case 'date':
				$from = $strf_syntax;
				$to   = $date_syntax;
				break;

			case 'strf':
				$from = $date_syntax;
				$to   = $strf_syntax;
				break;

			default:
				return false;
		}

		$pattern = array_map(
			function ( $s) {
				return '/(?<!\\\\|\%)' . $s . '/';
			},
			$from
		);

		return preg_replace( $pattern, $to, $format );
	}

	/**
	* Equivalent to `date_format_to( $format, 'date' )`
	*
	* @param string $strf_format A `strftime()` date/time format
	* @return string
	*/
	static public function strftime_format_to_date_format( $strf_format )
	{
		return self::date_format_to( $strf_format, 'date' );
	}

	/**
	* Equivalent to `convert_datetime_format_to( $format, 'strf' )`
	*
	* @param string $date_format A `date()` date/time format
	* @return string
	*/
	static public function date_format_to_strftime_format( $date_format )
	{
		return self::date_format_to( $date_format, 'strf' );
	}

	static public function edad(\DateTime $nacimiento, ?\DateTime $adiade = null )
	{
		if ($adiade === null) {
			$adiade = new \DateTime("now", $nacimiento->getTimezone());
		}
		$age = $nacimiento->diff($adiade)->y;
		return $age;
	}

	public function calcNights(YADTC $other)
	{
		$this->resetTime();
		$other->resetTime();
		$diff = $this->diff($other);
		return $diff->d;
	}

    public function resetTime()
    {
        $this->setTime(0,0,0);
    }

    public function addDays($days)
    {
		if ($days < 0) {
			$this->modify("$days days");
		} else {
			$this->modify("+$days days");
		}
		return $this;
    }

	function addMonths(int $months)
	{
		// We extract the day of the month as $start_day
		$start_day = (int) $this->format('j');
		// We add months to the given date
		if ($months > 0) {
			$this->modify("+{$months} month");
		} else {
			$this->modify("{$months} month");
		}
		// We extract the day of the month again so we can compare
		$end_day = (int) $this->format('j');
		if ($start_day !== $end_day)
		{
			// The day of the month isn't the same anymore, so we correct the date
			$this->modify('last day of last month');
		}
		return $this;
	}

    /**
     * Converts a time-type string to hours or minutes or seconds
     */
    static public function timeToFloat($time, $to = 'horas'){

        $hours = date('H', strtotime($time));
        $minutes = date('i', strtotime($time));
        $seconds = date('s', strtotime($time));

        switch($to){
            case 'horas':
                $float = $hours + ($minutes / 60) + ($seconds / 3600);
                return number_format($float, 4);
                break;
            case 'minutos':
                $float = ($hours * 60) + $minutes + ($seconds / 60);
                return number_format($float, 4);
                break;
            case 'segundos':
                return ($hours * 3600) + ($minutes * 60) + $seconds;
                break;
        }
    }
    /**
     * Converts a float to the time format passed as parameter
     */
    static public function floatToTime($float, $format = 'H:i'){

        $float = number_format($float, 4);

        switch($format){
            case 'H:i:s':
                $hourFraction = $float - (int)$float;
                $minutes = $hourFraction * 60;
                $minutesFraction = $minutes - (int)$minutes;
                $seconds = $minutesFraction * 60;
                $hours = (int)$float;
                $minutes = (int)$minutes;
                $seconds = (int)$seconds;
                return str_pad($hours, 2, '0', STR_PAD_LEFT) . ':' . str_pad($minutes, 2, '0', STR_PAD_LEFT) . ':' . str_pad($seconds, 2, '0', STR_PAD_LEFT);
                break;
            case 'H:i':
                $hourFraction = $float - (int)$float;
                $minutes = round($hourFraction * 60);
                $minutesFraction = $minutes - (int)$minutes;
                $hours = (int)$float;
                $minutes = (int)$minutes;
                return str_pad($hours, 2, '0', STR_PAD_LEFT) . ':' . str_pad($minutes, 2, '0', STR_PAD_LEFT);
                break;
            case 'H':
                return $float;
                break;
        }
    }

    const FORMAT_SPANISH = "d 'de' MMMM 'de' yyyy";
	public function spanish($format = self::FORMAT_SPANISH)
	{
		return Yii::$app->formatter->asDate($this, $format);
	}


	static public function selectMonths(int $nyears = 2, ?int $year_ini = null)
	{
		static $months = ['enero','febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

		if ($year_ini === null) {
			$year_ini = strftime('%Y',time());
		}
		$ret = [];
		for( $y=$year_ini; $y<$year_ini+$nyears; ++$y) {
			$i=1;
			foreach ($months as $m) {
				$ret[$y.'-'.str_pad($i++,2,'0',STR_PAD_LEFT).'-01']=$m.' '.$y;
			}
		}
		return $ret;
	}

	static public function selectMonthsBetween($date_ini, $date_fin)
	{
		static $months = [ 1 => 'enero','febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        $fecha_ini = self::createFromFormat('Y-m-d', $date_ini);
        $fecha_fin = self::createFromFormat('Y-m-d', $date_fin);

		$ret = [];
        $primer_anyo = $fecha_ini->year();
        $ultimo_anyo = $fecha_fin->year();

        for ($y = $fecha_ini->year(); $y <= $fecha_fin->year() ; ++$y) {
			foreach ($months as $num_mes => $nombre_mes) {
                if ($primer_anyo === $y) {
                    if ($num_mes < $fecha_ini->month()) continue;
                }
                if ($ultimo_anyo === $y) {
                    if ($num_mes > $fecha_fin->month()) continue;
                }
                $ret[$y.'-'.str_pad($num_mes,2,'0',STR_PAD_LEFT).'-01'] = $nombre_mes.' '.$y;
			}
		}
		return $ret;
	}

	static public function guessTypeFromFormat($format): string
	{
		$dateIndicators = ['d', 'j', 'D', 'l', 'N', 'S', 'w', 'z', 'W', 'F', 'm', 'M', 'n', 't', 'L', 'o', 'Y', 'y'];
		$timeIndicators = ['a', 'A', 'B', 'g', 'G', 'h', 'H', 'i', 's', 'u', 'e', 'I', 'O', 'P', 'T', 'Z'];

		$isDate = false;
		$isDateTime = false;
		$isTime = false;

		for ($i = 0; $i < strlen($format); $i++) {
			$char = $format[$i];
			if ($char === '\\') {
				$i++; // Skip the next character after backslash
				continue;
			}
			if (in_array($char, $dateIndicators, true)) {
				$isDate = true;
			} elseif (in_array($char, $timeIndicators, true)) {
				$isTime = true;
			}
		}

		if ($isDate && $isTime) {
			return 'datetime';
		} else if ($isDate) {
			return 'date';
		} else if ($isTime) {
			return 'time';
		} else {
			throw new \Exception($format . ': unable to guess type from format');
		}
	}

	public static function getTimeStringAgoInWord($date)
	{
		return static::asDuration($date);
	}

	/**
	 * Converts a timestamp, a date string or a DateTime object to a unix timestamp.
	 */
	public static function anyDateTimeToUnixTime($datetime): ?int
	{
		if ($datetime instanceof \DateTime) {
			return $datetime->getTimestamp();
		}
		if (is_int($datetime)) {
			return $datetime;
		}
		if ($datetime === null || $datetime === '') {
			return null;
		}
		return static::fromString($datetime)?->getTimestamp();
	}

    /**
     * Returns time ago in words.
     * @param int $timestamp
     * @return string
     */
    public static function asDuration($timestamp)
    {

        $difference = time() - static::anyDateTimeToUnixTime($timestamp);
        $ret = Yii::$app->formatter->asDuration($difference, ",");
        $parts = explode(",", $ret);
        if (count($parts) >= 2) {
			return $parts[0] . " y " . $parts[1];
		} else {
			return $ret;
		}
    }

	public static function datetimeDiffToString($fecha_ini, $fecha_fin)
	{
		$ds = new \DateTime($fecha_ini);
		$de = new \DateTime($fecha_fin);
		$diff = $de->diff($ds);
		return $diff->format("%H:%I:%S");
	}


} // class YADTC


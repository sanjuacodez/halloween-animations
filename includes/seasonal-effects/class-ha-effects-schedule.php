<?php
/**
 * Schedule for the seasonal animations: run between two dates, optionally every year.
 *
 * Dates are whole days in the site's timezone and both ends are inclusive.
 * With "repeat every year" only the month and day count, and a window may run
 * across New Year (for example 1 December to 6 January).
 *
 * @package Halloween_Animations
 */

if (!defined('ABSPATH')) {
    exit;
}

class HA_Effects_Schedule {

    /**
     * One-click date ranges (month-day, repeated every year).
     *
     * @return array[]
     */
    public static function presets() {
        return array(
            'halloween'   => array('label' => __('Halloween', 'halloween-animations'), 'start' => '10-15', 'end' => '11-01'),
            'blackfriday' => array('label' => __('Black Friday & Cyber Monday', 'halloween-animations'), 'start' => '11-20', 'end' => '12-02'),
            'christmas'   => array('label' => __('Christmas', 'halloween-animations'), 'start' => '12-01', 'end' => '12-26'),
            'newyear'     => array('label' => __('New Year', 'halloween-animations'), 'start' => '12-27', 'end' => '01-03'),
            'valentines'  => array('label' => __("Valentine's Day", 'halloween-animations'), 'start' => '02-01', 'end' => '02-14'),
        );
    }

    /** The preset that suits a template from the Templates tab, or ''. */
    public static function preset_for_template($template_id) {
        $map = array(
            'blackfriday' => 'blackfriday',
            'cybermonday' => 'blackfriday',
            'christmas'   => 'christmas',
            'newyear'     => 'newyear',
            'valentines'  => 'valentines',
            'halloween'   => 'halloween',
        );
        return isset($map[$template_id]) ? $map[$template_id] : '';
    }

    /**
     * Full dates (Y-m-d) for a preset: the window that is running today, or the next one.
     *
     * @param array             $preset One entry of presets().
     * @param DateTimeInterface $now    Defaults to the current time in the site's timezone.
     * @return string[] array( start, end )
     */
    public static function preset_dates(array $preset, $now = null) {
        $now   = $now ? $now : current_datetime();
        $state = self::evaluate(
            array(
                'schedule_enabled' => 1,
                'schedule_repeat'  => 1,
                'schedule_start'   => '2000-' . $preset['start'],
                'schedule_end'     => '2000-' . $preset['end'],
            ),
            $now
        );
        return array($state['start'], $state['end']);
    }

    /** A valid Y-m-d date, or ''. */
    public static function valid_date($value) {
        $value = is_string($value) ? trim($value) : '';
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return '';
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : '';
    }

    /**
     * The schedule settings, normalised.
     *
     * @param array $settings The halloween_animations_settings option.
     * @return array enabled, start, end, repeat
     */
    public static function config($settings) {
        if (!is_array($settings)) { // A damaged option must never take a screen down.
            $settings = array();
        }
        return array(
            'enabled' => !empty($settings['schedule_enabled']),
            'start'   => self::valid_date(isset($settings['schedule_start']) ? $settings['schedule_start'] : ''),
            'end'     => self::valid_date(isset($settings['schedule_end']) ? $settings['schedule_end'] : ''),
            'repeat'  => !empty($settings['schedule_repeat']),
        );
    }

    /** Whether the effects may run right now. Without a schedule they always may. */
    public static function is_active($settings) {
        $state = self::evaluate($settings, current_datetime());

        /**
         * Filter whether the schedule lets the effects run.
         *
         * @param bool  $active   Result of the schedule.
         * @param array $state    See HA_Effects_Schedule::evaluate().
         * @param array $settings The plugin settings.
         */
        return (bool) apply_filters('halloween_animations_schedule_active', $state['active'], $state, $settings);
    }

    /**
     * Where "now" falls in the schedule.
     *
     * @param array             $settings The halloween_animations_settings option.
     * @param DateTimeInterface $now      Time to test, in the site's timezone.
     * @return array {
     *     @type string $status  off | running | waiting | ended
     *     @type bool   $active  Whether effects may run.
     *     @type string $start   Y-m-d of the running or next window ('' when off).
     *     @type string $end     Y-m-d of the running or next window ('' when off).
     *     @type int    $days    Days until it starts (waiting) or days left including today (running).
     *     @type bool   $repeat  Whether it repeats every year.
     * }
     */
    public static function evaluate($settings, $now) {
        $cfg   = self::config($settings);
        $state = array('status' => 'off', 'active' => true, 'start' => '', 'end' => '', 'days' => 0, 'repeat' => $cfg['repeat']);

        if (!$cfg['enabled'] || '' === $cfg['start'] || '' === $cfg['end']) {
            return $state;
        }

        $today = $now->format('Y-m-d');

        if (!$cfg['repeat']) {
            $start = $cfg['start'];
            $end   = $cfg['end'];
            if ($end < $start) { // Saved backwards by hand: read it the sensible way round.
                list($start, $end) = array($end, $start);
            }
            $state['start'] = $start;
            $state['end']   = $end;
            if ($today < $start) {
                $state['status'] = 'waiting';
                $state['active'] = false;
                $state['days']   = self::days_between($today, $start);
            } elseif ($today > $end) {
                $state['status'] = 'ended';
                $state['active'] = false;
            } else {
                $state['status'] = 'running';
                $state['days']   = self::days_between($today, $end) + 1;
            }
            return $state;
        }

        // Every year: only the month and day matter.
        $sm   = (int) substr($cfg['start'], 5, 2);
        $sd   = (int) substr($cfg['start'], 8, 2);
        $em   = (int) substr($cfg['end'], 5, 2);
        $ed   = (int) substr($cfg['end'], 8, 2);
        $wrap = ($sm * 100 + $sd) > ($em * 100 + $ed); // For example 1 December to 6 January.
        $year = (int) substr($today, 0, 4);
        $next = '';
        $next_end = '';

        foreach (array($year - 1, $year, $year + 1) as $y) {
            $window_start = self::month_day($y, $sm, $sd);
            $window_end   = self::month_day($wrap ? $y + 1 : $y, $em, $ed);

            if ($window_start <= $today && $today <= $window_end) {
                $state['status'] = 'running';
                $state['start']  = $window_start;
                $state['end']    = $window_end;
                $state['days']   = self::days_between($today, $window_end) + 1;
                return $state;
            }
            if ($window_start > $today && ('' === $next || $window_start < $next)) {
                $next     = $window_start;
                $next_end = $window_end;
            }
        }

        $state['status'] = 'waiting';
        $state['active'] = false;
        $state['start']  = $next;
        $state['end']    = $next_end;
        $state['days']   = self::days_between($today, $next);
        return $state;
    }

    /**
     * Short wording for the dashboard and the Schedule tab.
     *
     * @param array $state Result of evaluate().
     * @return array tone (active | inactive | info), title, text
     */
    public static function describe(array $state) {
        $title = __('Schedule', 'halloween-animations');

        if ('running' === $state['status']) {
            return array(
                'tone'  => 'active',
                'title' => $title,
                'text'  => sprintf(
                    /* translators: %s: date the effects stop */
                    __('Running until %s', 'halloween-animations'),
                    self::format($state['end'])
                ),
            );
        }
        if ('waiting' === $state['status']) {
            $when = 1 === $state['days']
                ? __('Starts tomorrow', 'halloween-animations')
                : sprintf(
                    /* translators: %d: number of days */
                    _n('Starts in %d day', 'Starts in %d days', $state['days'], 'halloween-animations'),
                    $state['days']
                );
            return array('tone' => 'info', 'title' => $title, 'text' => $when . ' (' . self::format($state['start']) . ')');
        }
        if ('ended' === $state['status']) {
            return array(
                'tone'  => 'inactive',
                'title' => $title,
                'text'  => sprintf(
                    /* translators: %s: date the effects stopped */
                    __('Ended %s, effects are off', 'halloween-animations'),
                    self::format($state['end'])
                ),
            );
        }
        return array('tone' => 'info', 'title' => $title, 'text' => __('Not scheduled, always on', 'halloween-animations'));
    }

    /** Days a yearly window covers (it may run across New Year); start and end are Y-m-d, only month and day count. */
    public static function yearly_window_days($start, $end) {
        $from = substr($start, 5);
        $to   = substr($end, 5);
        $to_year = $from > $to ? 2002 : 2001;
        return (int) round((strtotime($to_year . '-' . $to . ' 00:00:00 UTC') - strtotime('2001-' . $from . ' 00:00:00 UTC')) / DAY_IN_SECONDS) + 1;
    }

    /** A Y-m-d date in the site's date format. */
    public static function format($ymd) {
        if ('' === $ymd) {
            return '';
        }
        try {
            $stamp = (new DateTimeImmutable($ymd . ' 12:00:00', wp_timezone()))->getTimestamp();
        } catch (Exception $e) {
            return $ymd;
        }
        return wp_date(get_option('date_format'), $stamp);
    }

    /** Y-m-d for a month and day of a year; 29 February becomes 28 February in other years. */
    protected static function month_day($year, $month, $day) {
        $last = (int) gmdate('t', gmmktime(0, 0, 0, $month, 1, $year));
        return sprintf('%04d-%02d-%02d', $year, $month, min($day, $last));
    }

    /** Whole days from one Y-m-d date to another (negative when the second is earlier). */
    protected static function days_between($from, $to) {
        return (int) round((strtotime($to . ' 00:00:00 UTC') - strtotime($from . ' 00:00:00 UTC')) / DAY_IN_SECONDS);
    }
}

"""Read only ZKTeco-style attendance timestamps; no biometric templates or device writes.

The device IP and port are fixed by server configuration, not a browser input.
Output is bounded JSON; error codes are safe to display in HR.
"""
import datetime as dt
import json
import os
import sys


def fail(code):
    sys.stdout.write(json.dumps({'ok': False, 'error_code': code}, separators=(',', ':')))
    return 1


def attendance_days(punches, cutoff, today):
    groups = {}
    has_checkout_state = False
    for punch in punches:
        timestamp = getattr(punch, 'timestamp', None)
        user_id = str(getattr(punch, 'user_id', '')).strip()
        if not user_id or not isinstance(timestamp, dt.datetime):
            continue
        if not cutoff <= timestamp.date() <= today:
            continue
        state = getattr(punch, 'punch', None)
        if state in (2, 3):  # Break punches are separate from arrival and departure.
            continue
        has_checkout_state = has_checkout_state or state == 1
        key = (user_id, timestamp.strftime('%Y-%m-%d'))
        groups.setdefault(key, set()).add((timestamp.strftime('%H:%M:%S'), state))

    days = []
    for (user_id, day), entries in sorted(groups.items()):
        arrivals, departures = [], []
        for time, state in entries:
            if state in (1, 5):
                departures.append(time)
            elif state == 4 or (state == 0 and has_checkout_state):
                arrivals.append(time)
            # Some devices send the default Check In state for every punch.
            elif time < '12:00:00':
                arrivals.append(time)
            else:
                departures.append(time)
        days.append({'user_id': user_id, 'date': day,
                     'check_in': min(arrivals, default=None), 'check_out': max(departures, default=None)})
    return days


def main():
    try:
        from zk import ZK
    except ImportError:
        return fail('PYZK_NOT_INSTALLED')

    try:
        ip = os.environ['KP_DEVICE_IP']
        port = int(os.environ.get('KP_DEVICE_PORT', '4370'))
        password = int(os.environ.get('KP_DEVICE_PASSWORD', '0'))
        lookback = max(1, min(180, int(os.environ.get('KP_SYNC_DAYS', '60'))))
        cutoff = dt.datetime.now().date() - dt.timedelta(days=lookback - 1)
        forced_udp = os.environ.get('KP_DEVICE_UDP') == '1'
    except (KeyError, ValueError):
        return fail('BAD_CONFIGURATION')

    probe_only = '--probe' in sys.argv[1:]
    conn = None
    # Many 4370 devices accept TCP, some use UDP. Try the requested protocol first.
    # A currently connected legacy attendance application may hold the connection.
    attempts = [True, False] if forced_udp else [False, True]
    for udp in attempts:
        try:
            conn = ZK(ip, port=port, timeout=6, password=password,
                      force_udp=udp, ommit_ping=True).connect()
            if conn is not None:
                break
        except Exception:
            conn = None

    if conn is None:
        return fail('DEVICE_UNREACHABLE')

    try:
        # Diagnostic probe does NOT fetch employees, punches, or biometric templates.
        if probe_only:
            sys.stdout.write(json.dumps({'ok': True, 'probe': 'connected'}, separators=(',', ':')))
            return 0
        # Device stays enabled and retains all original attendance data.
        punches = conn.get_attendance() or []
        days = attendance_days(punches, cutoff, dt.datetime.now().date())
        if len(days) > 9000:
            return fail('TOO_MANY_DAYS')
        sys.stdout.write(json.dumps({'ok': True, 'days': days,
                                     'device_records': len(punches)}, separators=(',', ':')))
        return 0
    except Exception:
        return fail('DEVICE_READ_FAILED')
    finally:
        try:
            conn.disconnect()
        except Exception:
            pass


if __name__ == '__main__':
    sys.exit(main())

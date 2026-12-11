#!/bin/sh
# Used as CLAMSCAN_BINARY. Streams the file to the clamav container; same exit codes as clamscan
# (0 clean, 1 infected, anything else = unavailable, so uploads stay unreadable).
exec clamdscan --config-file=/etc/clamav/clamd-remote.conf --stream "$@"

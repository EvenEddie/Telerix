#!/bin/bash
sudo asterisk -rx 'core show channels concise' | grep -c '^PJSIP/'

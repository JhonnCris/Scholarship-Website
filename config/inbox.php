<?php

return ['seconds' => max(15, (int) env('INBOX_POLL_SECONDS', 30))];

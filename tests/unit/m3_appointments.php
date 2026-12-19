<?php
declare(strict_types=1);

// Module 3, unit: time arithmetic, the status workflow and email safety.

test('times convert to minutes and back', function () {
    assert_same(570, tmin('09:30'));
    assert_same(570, tmin('09:30:00'));
    assert_same('09:30', min_to_time(570));
    assert_same('17:00', min_to_time(tmin('17:00')));
});

test('status workflow: only the steps in Table 19 are allowed', function () {
    assert_eq(['confirmed', 'cancelled'], APPT_TRANSITIONS['pending'], 'from pending');
    assert_eq(['completed', 'cancelled', 'no-show'], APPT_TRANSITIONS['confirmed'], 'from confirmed');
    assert_false(isset(APPT_TRANSITIONS['completed']), 'completed is final');
    assert_false(isset(APPT_TRANSITIONS['cancelled']), 'cancelled is final');
    assert_false(in_array('completed', APPT_TRANSITIONS['pending'], true), 'a request cannot jump to completed');
});

test('email headers: line breaks and control characters are removed', function () {
    assert_same('Max Bcc: x@example.test', mail_header_safe("Max\r\nBcc: x@example.test"));
    assert_same('Kulot', mail_header_safe("Kulot\x00"));
});

test('email body: greeting, paragraphs and the clinic sign-off', function () {
    $b = email_body('Rosa', ['First paragraph.', 'Second.']);
    assert_contains("Hello Rosa,\n\nFirst paragraph.\n\nSecond.", $b);
    assert_contains('Paws, Beaks & Hooves Veterinary Clinic', $b);
});

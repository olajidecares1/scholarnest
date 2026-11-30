<?php

namespace App\Support;

/**
 * Exam token slips on A4 (resources/views/school-admin/result-pins/pdf/tokens):
 * one labelled slip per student, this many to a page, so a slip is never
 * split across two pages. The School Admin's and the class teachers'
 * downloads use the same. Over the 15 a page the brief asks for.
 */
final class TokenSlips
{
    public const PER_PAGE = 16;
}

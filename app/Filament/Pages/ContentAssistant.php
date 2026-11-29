<?php

namespace App\Filament\Pages;

use App\Assistant\Topic;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/**
 * L'editor dei contenuti: intervista settimanale e bozze.
 *
 * È una terza conversazione, separata da spese e salute per la stessa ragione
 * delle altre due: porta solo i propri strumenti, e quelli si pagano a ogni
 * domanda.
 */
class ContentAssistant extends Assistant
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|\UnitEnum|null $navigationGroup = 'Contenuti';

    protected static ?int $navigationSort = 0;

    protected static ?string $navigationLabel = 'Editor contenuti';

    protected static ?string $title = 'Editor contenuti';

    public function topic(): Topic
    {
        return Topic::Content;
    }
}

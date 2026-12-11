<?php

use App\Http\Middleware\AuthenticateMcpToken;
use App\Mcp\Servers\PortfolioServer;
use Laravel\Mcp\Facades\Mcp;

// The content board over MCP, for Personal Ticketing's assistant. The token is
// made from the content profile page: see AuthenticateMcpToken.
Mcp::web('/mcp/portfolio', PortfolioServer::class)
    ->middleware([AuthenticateMcpToken::class, 'throttle:60,1']);

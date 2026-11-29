<?php

namespace App\Services\Game;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\Helper\HelperService;

class GameResultService
{
   protected $helper;

    public function __construct()
    {
        $this->helper = new HelperService();
    }

    public function getBoxScore($request)
    {

        $show_stats = $request->show_stats;
        $game_id = $request->game_id; // Fetch game details from the schedule_view table and join with teams table
        $seasonId = $request->season_id; // Fetch game details from the schedule_view table and join with teams table
        $quarter = $request->quarter; // Fetch game details from the schedule_view table and join with teams table

        $scheduleViewTable = $this->helper->getScheduleViewDBName($seasonId);

        $game = DB::table($scheduleViewTable.' as schedule_view')
            ->join('teams as away_team', 'schedule_view.away_id', '=', 'away_team.id') // Join for away team
            ->join('teams as home_team', 'schedule_view.home_id', '=', 'home_team.id') // Join for home team
            ->leftJoin('team_season_info as away_team_info', function ($join) {
                $join->on('away_team_info.team_id', '=', 'away_team.id')
                    ->on('away_team_info.season_id', '=', 'schedule_view.season_id');
            })
            ->leftJoin('team_season_info as home_team_info', function ($join) {
                $join->on('home_team_info.team_id', '=', 'home_team.id')
                    ->on('home_team_info.season_id', '=', 'schedule_view.season_id');
            })
            ->leftJoin('coaches as away_team_coach', 'away_team_coach.id', '=', 'away_team_info.coach_id') // Join for away team
            ->leftJoin('coaches as home_team_coach', 'home_team_coach.id', '=', 'home_team_info.coach_id') // Join for home team
            ->where('schedule_view.game_id', $game_id)
            ->select(
                'schedule_view.*', // Select all columns from schedule_view
                'away_team_coach.name as away_team_coach_name',
                'home_team_coach.name as home_team_coach_name',
                'away_team.description as away_description',
                'away_team.sponsor as away_sponsor',
                'away_team.primary_color as away_primary_color',
                'away_team.secondary_color as away_secondary_color',
                'away_team.city as away_city',
                'away_team.acronym as away_team_acronym',
                'home_team.description as home_description',
                'home_team.sponsor as home_sponsor',
                'home_team.primary_color as home_primary_color',
                'home_team.secondary_color as home_secondary_color',
                'home_team.city as home_city',
                'home_team.acronym as home_team_acronym',
            )
            ->first();

        if (!$game) {
            return response()->json([
                'message' => 'Game not found',
                'source' => $scheduleViewTable,
                'game_id' => $game_id,
            ], 404);
        }

        $playerGameStatsDBName = $this->helper->getPlayerStatsDatabaseName($game->season_id);
        $seasonStatsDBName = $this->helper->getSeasonStatsDBName($game->season_id);
        $playerQuarterStatsDBName = $this->helper->getPlayerQuarterStatsDatabaseName($game->season_id);

        $playerDatabase = $quarter == 0 ? $playerGameStatsDBName : $playerQuarterStatsDBName;

        $query = DB::table($playerDatabase.' as player_game_stats')
            ->leftJoin('players as p', 'player_game_stats.player_id', '=', 'p.id') // Alias for players table
            ->leftJoin('teams as drafted_team', 'drafted_team.id', '=', 'p.drafted_team_id') // Alias for drafted teams
            ->leftJoin('teams as t', 'player_game_stats.team_id', '=', 't.id') // Alias for teams table
            ->leftJoin( $seasonStatsDBName.' as pss', function ($join) {
                $join->on('pss.player_id', '=', 'p.id')
                    ->on('pss.season_id', '=', 'player_game_stats.season_id'); // Join player_season_stats on player_id and season_id
            })
            ->leftJoin('teams as r', 'pss.team_id', '=', 'r.id') // Alias for teams table
            ->leftJoin('season_awards as sa', 'sa.player_id', '=', 'p.id')
            ->leftJoin('player_playoff_appearances as ppa', 'ppa.player_id', '=', 'p.id')
            ->leftJoin('player_game_highs as pgh', 'pgh.player_id', '=', 'p.id')
            ->select(
                'player_game_stats.player_id',
                'p.name as player_name',
                'p.is_rookie',
                'player_game_stats.is_starter',
                'p.draft_status',
                'player_game_stats.is_injured',
                'p.draft_id',
                'p.age',
                'drafted_team.acronym as drafted_team_acro',
                'player_game_stats.team_id',
                'player_game_stats.game_id',
                'player_game_stats.season_id as game_season_id',
                'pss.season_id as stats_season_id',
                't.name as team_name',
                'r.acronym as team_acronym',
                'player_game_stats.role as player_role',
                'p.position as position',
                'player_game_stats.points',
                'player_game_stats.assists',
                'player_game_stats.rebounds',
                'player_game_stats.steals',
                'player_game_stats.blocks',
                'player_game_stats.turnovers',
                'player_game_stats.fouls',
                'player_game_stats.minutes',
                'player_game_stats.field_goal_percentage',
                'player_game_stats.field_goal_attempts',
                'player_game_stats.field_goals_made',
                'player_game_stats.two_point_percentage',
                'player_game_stats.two_point_attempts',
                'player_game_stats.two_pointers_made',
                'player_game_stats.three_point_percentage',
                'player_game_stats.three_point_attempts',
                'player_game_stats.three_pointers_made',
                'player_game_stats.free_throw_percentage',
                'player_game_stats.free_throw_attempts',
                'player_game_stats.free_throws_made',
                'player_game_stats.per',
                'player_game_stats.ts_percent',
                'player_game_stats.is_fouled_out',
                'player_game_stats.eff',
                'ppa.championships_won',
                'ppa.conference_championships_won',
                'ppa.round_of_16_appearances as playoff_appearance',
                'pgh.all_star_count as all_star_count',

                // Determine if the player is the Finals MVP for this season
                DB::raw("CASE WHEN p.id = (SELECT finals_mvp_id FROM seasons WHERE seasons.finals_mvp_id = p.id LIMIT 1) THEN 1 ELSE 0 END as is_finals_mvp"),
                DB::raw("(SELECT CASE WHEN EXISTS (SELECT 1 FROM season_awards sa WHERE sa.player_id = p.id AND sa.award_name = 'all-rookie') THEN 1 ELSE 0 END) AS is_all_rookie"),
                DB::raw("(SELECT CASE WHEN EXISTS (SELECT 1 FROM season_awards sa WHERE sa.player_id = p.id AND sa.award_name = 'Best Defensive Player') THEN 1 ELSE 0 END) AS is_defensive_poy"),
                DB::raw("(SELECT CASE WHEN EXISTS (SELECT 1 FROM season_awards sa WHERE sa.player_id = p.id AND sa.award_name = 'Sixth Man of the Year') THEN 1 ELSE 0 END) AS is_sixth_man"),
                DB::raw("(SELECT CASE WHEN EXISTS (SELECT 1 FROM season_awards sa WHERE sa.player_id = p.id AND sa.award_name = 'Rookie of the Season') THEN 1 ELSE 0 END) AS is_rookie_poy"),
                DB::raw("(SELECT CASE WHEN EXISTS (SELECT 1 FROM season_awards sa WHERE sa.player_id = p.id AND sa.award_name = 'Most Improved Player') THEN 1 ELSE 0 END) AS is_most_improved"),
                DB::raw("(SELECT CASE WHEN EXISTS (SELECT 1 FROM season_awards sa WHERE sa.player_id = p.id AND sa.award_name = 'Best Overall Player') THEN 1 ELSE 0 END) AS is_season_mvp"),
            )
            ->where('player_game_stats.game_id', $game_id);
        
        if($quarter > 0){
            $query->where('player_game_stats.quarter', $quarter);
        }

        $playerStats = $query->groupBy(
                'player_game_stats.player_id',
                'p.id',
                'p.name',
                'p.is_rookie',
                'p.draft_status',
                'p.draft_id',
                'p.age',
                'drafted_team.acronym',
                'player_game_stats.team_id',
                'player_game_stats.game_id',
                'player_game_stats.season_id',
                'pss.season_id',
                't.name',
                'player_game_stats.role',
                'player_game_stats.is_injured',
                'p.position',
                'player_game_stats.points',
                'player_game_stats.assists',
                'player_game_stats.rebounds',
                'player_game_stats.steals',
                'player_game_stats.blocks',
                'player_game_stats.turnovers',
                'player_game_stats.fouls',
                'player_game_stats.minutes',
                'player_game_stats.field_goal_percentage',
                'player_game_stats.field_goal_attempts',
                'player_game_stats.field_goals_made',
                'player_game_stats.two_point_percentage',
                'player_game_stats.two_point_attempts',
                'player_game_stats.two_pointers_made',
                'player_game_stats.three_point_percentage',
                'player_game_stats.three_point_attempts',
                'player_game_stats.three_pointers_made',
                'player_game_stats.free_throw_percentage',
                'player_game_stats.free_throw_attempts',
                'player_game_stats.free_throws_made',
                'player_game_stats.per',
                'player_game_stats.ts_percent',
                'player_game_stats.eff'
            )
            ->get()
            ->keyBy('player_id');

        // Calculate stat leaders with qualification thresholds
        $statLeaders = [
            'points' => $playerStats->sortByDesc('points')->first(),
            'assists' => $playerStats->sortByDesc('assists')->first(),
            'rebounds' => $playerStats->sortByDesc('rebounds')->first(),
            'steals' => $playerStats->sortByDesc('steals')->first(),
            'blocks' => $playerStats->sortByDesc('blocks')->first(),
            'field_goal_percent' => $playerStats->filter(function ($stat) {
                return $stat->field_goal_attempts >= 5;
            })->sortByDesc('field_goal_percentage')->first(),
            'three_pointers' => [
                'made' => $playerStats->sortByDesc('three_pointers_made')->first(),
                'percent' => $playerStats->filter(function ($stat) {
                    return $stat->three_point_attempts >= 3;
                })->sortByDesc('three_point_percentage')->first()
            ],
            'free_throw_percent' => $playerStats->filter(function ($stat) {
                return $stat->free_throw_attempts >= 2;
            })->sortByDesc('free_throw_percentage')->first(),
            'advanced' => [
                'per' => $playerStats->sortByDesc('per')->first(),
                'ts_percent' => $playerStats->sortByDesc('ts_percent')->first(),
                'eff' => $playerStats->sortByDesc('eff')->first()
            ]
        ];

        // Add defensive stats leader (combination of steals and blocks)
        $statLeaders['defensive'] = $playerStats->sortByDesc(function ($stat) {
            return $stat->steals + $stat->blocks;
        })->first();

        // Add efficiency leader (PTS + REB + AST)
        $statLeaders['efficiency'] = $playerStats->sortByDesc(function ($stat) {
            return $stat->points + $stat->rebounds + $stat->assists;
        })->first();

        $randomSeasonStatsLeaders = $this->getStatsLeaders($game->season_id);
        // Determine the winning team
        $winningTeamId = $game->winner_id;

        // Filter player stats for the winning team
        $winningTeamPlayersStats = $playerStats->filter(function ($stat) use ($winningTeamId) {
            return $stat->team_id == $winningTeamId;
        });

        // Determine the best player of the winning team
        // $bestWinningTeamPlayer = $winningTeamPlayersStats->sort(function ($a, $b) {
        //     $aStats = $a->points + $a->assists + $a->rebounds + $a->steals + $a->blocks;
        //     $bStats = $b->points + $b->assists + $b->rebounds + $b->steals + $b->blocks;
        //     return $bStats <=> $aStats;
        // })->first();

        $bestWinningTeamPlayer = $winningTeamPlayersStats
            ->sortByDesc('eff')
            ->first();



        // Fetch player details for the best player of the winning team if exists
        $bestWinningTeamPlayerDetails = $bestWinningTeamPlayer ? [
            'game_id' => $bestWinningTeamPlayer->game_id,
            'name' => $bestWinningTeamPlayer->player_name,
            'team' => $bestWinningTeamPlayer->team_name,
            'age' => $bestWinningTeamPlayer->age,
            'position' => $bestWinningTeamPlayer->position,
            'points' => $bestWinningTeamPlayer->points,
            'assists' => $bestWinningTeamPlayer->assists,
            'rebounds' => $bestWinningTeamPlayer->rebounds,
            'steals' => $bestWinningTeamPlayer->steals,
            'blocks' => $bestWinningTeamPlayer->blocks,
            'turnovers' => $bestWinningTeamPlayer->turnovers,
            'fouls' => $bestWinningTeamPlayer->fouls,
            'fg_made' => $bestWinningTeamPlayer->field_goals_made,
            'ft_made' => $bestWinningTeamPlayer->free_throws_made,
            'three_points_made' => $bestWinningTeamPlayer->three_pointers_made,
            'fg_percent' => number_format($bestWinningTeamPlayer->field_goal_percentage,0),
            'three_point_percentage' => number_format($bestWinningTeamPlayer->three_point_percentage,0),
            'ft_percent' => number_format($bestWinningTeamPlayer->free_throw_percentage,0),
            'eff' => $bestWinningTeamPlayer->eff,
            'role' => $bestWinningTeamPlayer->player_role,
            'minutes' => $bestWinningTeamPlayer->minutes,
            'draft_id' => $bestWinningTeamPlayer->draft_id,
            'draft_status' => $bestWinningTeamPlayer->draft_status,
            'drafted_team_acro' => $bestWinningTeamPlayer->drafted_team_acro,
            'awards' => $bestWinningTeamPlayer->awards ?? null,
            'finals_mvp' => $bestWinningTeamPlayer->finals_mvp ?? null,
            'championships_won' => $bestWinningTeamPlayer->championships_won ?? null,
            'conference_championship_won' => $bestWinningTeamPlayer->conference_championship_won ?? null,
            'playoff_appearance' => $bestWinningTeamPlayer->playoff_appearance ?? null,
            'is_finals_mvp' => $bestWinningTeamPlayer->is_finals_mvp,
            'is_season_mvp' => $bestWinningTeamPlayer->is_season_mvp,
            'is_defensive_poy' => $bestWinningTeamPlayer->is_defensive_poy,
            'is_rookie_poy' => $bestWinningTeamPlayer->is_rookie_poy,
            'is_most_improved' => $bestWinningTeamPlayer->is_most_improved,
            'is_all_rookie' => $bestWinningTeamPlayer->is_all_rookie,
            'all_star_count' => $bestWinningTeamPlayer->all_star_count,
        ] : null;

        $homeTeamStreak = $this->getTeamStreak($game->home_id, $game->id, $seasonId);
        $awayTeamStreak = $this->getTeamStreak($game->away_id, $game->id, $seasonId);

        // Query to get head-to-head record
        $headToHeadRecord = $this->getHeadToHeadRecord($game->home_id, $game->away_id);

        $quarterBreakDown = $this->getQuarterBreakDown($game->game_id,$game->season_id);

        $homeTeamPlayersArray = [];
        $awayTeamPlayersArray = [];
        $playByPlay = [];
        
        if ($show_stats) {
            // Fetch all players that might be relevant to the game (ignoring team_id here)
            $players = DB::table('players')
                ->whereIn('id', $playerStats->pluck('player_id')->toArray())
                ->get()
                ->keyBy('id');

            $playByPlayDB = $this->helper->getPlayByPlayDatabaseName($game->season_id);
            $basePlayByPlay = DB::table($playByPlayDB.' as pbp')
                ->join('teams','teams.id','=','pbp.team_id')
                ->select('teams.name as team_name','pbp.id','pbp.event_type','pbp.game_clock_seconds as clock','pbp.score_update','pbp.possession_number','pbp.quarter','pbp.description')
                ->where('pbp.game_id', $game->game_id);

            if($quarter != 0){
                $basePlayByPlay->where('pbp.quarter', $quarter);
            }

            $playByPlay = $basePlayByPlay
                        ->orderBy('pbp.id','desc')    
                        ->get();

            // Split player stats into home and away teams, using the game team IDs
            $homeTeamPlayers = $players->filter(function ($player) use ($game, $playerStats) {
                $playerStat = $playerStats->get($player->id);
                return $playerStat && $playerStat->team_id == $game->home_id;
            });

            $awayTeamPlayers = $players->filter(function ($player) use ($game, $playerStats) {
                $playerStat = $playerStats->get($player->id);
                return $playerStat && $playerStat->team_id == $game->away_id;
            });

            $homeTeamPlayersArray = $homeTeamPlayers->map(function ($player) use ($game,$playerStats) {
                $stats = $playerStats->get($player->id);

                // Field goal percentage, 2-point percentage, 3-point percentage, and free throw percentage calculation
                $fgPercentage = $stats && $stats->field_goal_percentage;
                $twoPPercentage = $stats && $stats->two_point_percentage;
                $threePPercentage = $stats && $stats->three_point_percentage;
                $ftPercentage = $stats && $stats->free_throw_percentage;

                // Calculate a composite score based on various stats (weights are customizable)
                $compositeScore = (
                    ($stats->points * 1) +
                    ($stats->assists * 1.5) +
                    ($stats->rebounds * 1.2) +
                    ($stats->steals * 2) +
                    ($stats->blocks * 2) -
                    ($stats->turnovers * 1) -
                    ($stats->fouls * 0.5)
                );

                $isSpecialRound = in_array($game->round,['all-rookie','all-star']);
                $playerNameFormatted = $isSpecialRound ?  $player->name.'('.$stats->team_acronym.')' :  $player->name;

                return [
                    'player_id' => $player->id,
                    'team_id' => $player->team_id,
                    'name' => $playerNameFormatted,
                    'position' => $player->position,
                    'role' => $player->role,
                    'fatigue' => $player->fatigue,
                    'is_rookie' => $player->is_rookie,
                    'is_injured' => $stats->is_injured,
                    'points' => $stats ? $stats->points : 0,
                    'assists' => $stats ? $stats->assists : 0,
                    'rebounds' => $stats ? $stats->rebounds : 0,
                    'steals' => $stats ? $stats->steals : 0,
                    'blocks' => $stats ? $stats->blocks : 0,
                    'turnovers' => $stats ? $stats->turnovers : 0,
                    'fouls' => $stats ? $stats->fouls : 0,
                    'minutes' => $stats ? $stats->minutes : 'DNP',
                    'field_goal_attempts' => $stats ? $stats->field_goal_attempts : 0,
                    'field_goals_made' => $stats ? $stats->field_goals_made : 0,
                    'two_point_attempts' => $stats ? $stats->two_point_attempts : 0,
                    'two_pointers_made' => $stats ? $stats->two_pointers_made : 0,
                    'three_point_attempts' => $stats ? $stats->three_point_attempts : 0,
                    'three_pointers_made' => $stats ? $stats->three_pointers_made : 0,
                    'free_throw_attempts' => $stats ? $stats->free_throw_attempts : 0,
                    'free_throws_made' => $stats ? $stats->free_throws_made : 0,
                    'field_goal_percentage' => $stats ? $stats->field_goal_percentage : 0,
                    'two_point_percentage' => $stats ? $stats->two_point_percentage : 0,
                    'three_point_percentage' => $stats ? $stats->three_point_percentage : 0,
                    'free_throw_percentage' => $ftPercentage,
                    'is_fouled_out' => $stats ? $stats->is_fouled_out : 0,
                    'is_starter' =>  $stats ? $stats->is_starter : 0,
                    'per' => $stats ? $stats->per : null,  // Player efficiency rating
                    'ts_percent' => $stats ? $stats->ts_percent : null,  // True shooting percentage
                    'efficiency' => $stats ? $stats->eff : null,  // Efficiency
                    'composite_score' => $compositeScore  // Add composite score to the array
                ];
            })->sortByDesc('minutes')->values()->toArray();  // Sort by composite score in descending order

            // Convert away team player stats to an array, including those with no recorded stats
            $awayTeamPlayersArray = $awayTeamPlayers->map(function ($player) use ($game,$playerStats) {
                $stats = $playerStats->get($player->id);

                // Field goal percentage, 2-point percentage, 3-point percentage, and free throw percentage calculation
                $fgPercentage = $stats && $stats->field_goal_attempts ? ($stats->field_goals_made / $stats->field_goal_attempts) * 100 : 0;
                $twoPPercentage = $stats && $stats->two_point_attempts ? ($stats->two_pointers_made / $stats->two_point_attempts) * 100 : 0;
                $threePPercentage = $stats && $stats->three_point_attempts ? ($stats->three_pointers_made / $stats->three_point_attempts) * 100 : 0;
                $ftPercentage = $stats && $stats->free_throw_attempts ? ($stats->free_throws_made / $stats->free_throw_attempts) * 100 : 0;

                // Calculate a composite score based on various stats (weights are customizable)
                $compositeScore = (
                    ($stats->points * 1) +
                    ($stats->assists * 1.5) +
                    ($stats->rebounds * 1.2) +
                    ($stats->steals * 2) +
                    ($stats->blocks * 2) -
                    ($stats->turnovers * 1) -
                    ($stats->fouls * 0.5)
                );

                $isSpecialRound = in_array($game->round,['all-rookie','all-star']);
                $playerNameFormatted = $isSpecialRound ?  $player->name.'('.$stats->team_acronym.')' :  $player->name;


                return [
                    'player_id' => $player->id,
                    'team_id' => $player->team_id,
                    'name' => $playerNameFormatted,
                    'position' => $player->position,
                    'role' => $player->role,
                    'fatigue' => $player->fatigue,
                    'is_rookie' => $player->is_rookie,
                    'is_injured' => $stats->is_injured,
                    'points' => $stats ? $stats->points : 0,
                    'assists' => $stats ? $stats->assists : 0,
                    'rebounds' => $stats ? $stats->rebounds : 0,
                    'steals' => $stats ? $stats->steals : 0,
                    'blocks' => $stats ? $stats->blocks : 0,
                    'turnovers' => $stats ? $stats->turnovers : 0,
                    'fouls' => $stats ? $stats->fouls : 0,
                    'minutes' => $stats ? $stats->minutes : 'DNP',
                    'field_goal_attempts' => $stats ? $stats->field_goal_attempts : 0,
                    'field_goals_made' => $stats ? $stats->field_goals_made : 0,
                    'two_point_attempts' => $stats ? $stats->two_point_attempts : 0,
                    'two_pointers_made' => $stats ? $stats->two_pointers_made : 0,
                    'three_point_attempts' => $stats ? $stats->three_point_attempts : 0,
                    'three_pointers_made' => $stats ? $stats->three_pointers_made : 0,
                    'free_throw_attempts' => $stats ? $stats->free_throw_attempts : 0,
                    'free_throws_made' => $stats ? $stats->free_throws_made : 0,
                    'field_goal_percentage' => $fgPercentage,
                    'two_point_percentage' => $twoPPercentage,
                    'three_point_percentage' => $threePPercentage,
                    'free_throw_percentage' => $ftPercentage,
                    'is_fouled_out' => $stats ? $stats->is_fouled_out : 0,
                    'is_starter' =>  $stats ? $stats->is_starter : 0,
                    'per' => $stats ? $stats->per : null,
                    'ts_percent' => $stats ? $stats->ts_percent : null,
                    'efficiency' => $stats ? $stats->eff : null,
                    'composite_score' => $compositeScore  // Add composite score to the array
                ];
            })->sortByDesc('composite_score')->values()->toArray();  // Sort by composite score in descending order
        }
        $homeTeamRatings = $this->getTeamRatingsPerSeason($game->season_id, $game->home_id,$game->game_id);
        $awayTeamRatings = $this->getTeamRatingsPerSeason($game->season_id, $game->away_id,$game->game_id);


        $injury = $this->getIngameInjury($game->game_id);

        $homePlayersFatigue = false;
        $awayPlayersFatigue = false;

        $seasonData = DB::table('seasons')
            ->join('leagues', 'seasons.league_id', '=', 'leagues.id')
            ->where('seasons.id', $game->season_id)
            ->select('seasons.name as season_name', 'leagues.id as league_id', 'leagues.name as league_name')
            ->first();

        $seasonName = $seasonData->season_name;
        $leagueName = $seasonData->league_name;

        $gameNews = DB::table('game_news')
            ->select('id', 'game_id', 'season_id', 'round', 'title', 'content', 'created_at', 'updated_at')
            ->where('game_id', $game->game_id)
            ->first();

        $homeConferenceRank = $this->helper->seasonConferenceRank($game->home_id,$game->season_id);
        $awayConferenceRank = $this->helper->seasonConferenceRank($game->away_id,$game->season_id);

        $isOT = $game->is_overtime;
        // Format data for box score
        $boxScore = [
            'game_id' => $game->game_id,
            'round' => $game->round,
            'play_by_play' => $playByPlay,
            'news' =>  $gameNews,
            'is_overtime' => $isOT,
            'injury' => $injury,
            'league_leaders' => $randomSeasonStatsLeaders,
            'per_quarter_breakdown' => $quarterBreakDown,
            'winner_team_id' => $winningTeamId,
            'home_team' => [
                'team_id' => $game->home_id, // Use the correct field from your query
                'name' => $game->home_team_name,
                'city' => $game->home_city,
                'acronym' => $game->home_team_acronym,
                'score' => $game->home_score,
                'primary_color' => $game->home_primary_color, // Add primary color
                'secondary_color' => $game->home_secondary_color, // Add secondary color
                'description' => $game->home_description, // Add secondary color
                'sponsor' => $game->home_sponsor, // Add secondary color
                'streak' => $homeTeamStreak,
                'ratings' => $homeTeamRatings,
                'coach' => $game->home_team_coach_name,
                'exhausted_players' => $homePlayersFatigue,
                'conference_rank' => $homeConferenceRank ?? 0
            ],
            'away_team' => [
                'team_id' => $game->away_id, // Use the correct field from your query
                'name' => $game->away_team_name,
                'city' => $game->away_city,
                'acronym' => $game->away_team_acronym,
                'score' => $game->away_score,
                'primary_color' => $game->away_primary_color, // Add primary color
                'secondary_color' => $game->away_secondary_color, // Add secondary color
                'description' => $game->away_description, // Add secondary color
                'sponsor' => $game->away_sponsor, // Add secondary color
                'streak' => $awayTeamStreak,
                'ratings' => $awayTeamRatings,
                'coach' => $game->away_team_coach_name,
                'exhausted_players' => $awayPlayersFatigue,
                'conference_rank' => $awayConferenceRank ?? 0
            ],
            'player_stats' => [
                'home' => $homeTeamPlayersArray,
                'away' => $awayTeamPlayersArray,
            ],
            'head_to_head_record' => $headToHeadRecord,
            'stat_leaders' => $statLeaders,
            'best_player' => $bestWinningTeamPlayerDetails,
            'total_players_played' => $playerStats->count(),
            'season_name' =>  $seasonName,
            'league_name' =>  $leagueName,
            'stats_source' => $playerDatabase
        ];

        return response()->json([
            'box_score' => $boxScore,
        ]);
    }

    private function getStatsLeaders($seasonId)
    {
        // List of possible stat types to randomize (both averages and totals)
        $statTypes = [
            'avg_points_per_game' => 'points per game',
            'avg_rebounds_per_game' => 'rebounds per game',
            'avg_assists_per_game' => 'assists per game',
            'avg_steals_per_game' => 'steals per game',
            'avg_blocks_per_game' => 'blocks per game',
            'avg_turnovers_per_game' => 'turnovers per game',
            'avg_fouls_per_game' => 'fouls',
            'total_points' => 'total points',
            'total_rebounds' => 'total rebounds',
            'total_assists' => 'total assists',
            'total_steals' => 'total steals',
            'total_blocks' => 'total blocks',
            'total_turnovers' => 'total turnovers',
            'total_fouls' => 'total fouls'
        ];

        // Randomly pick a stat type (this now includes total stats as well)
        $randomStatKey = array_rand($statTypes);
        $statType = $statTypes[$randomStatKey]; // Get the readable stat name (e.g., 'points', 'steals')
        $seasonStatsDBName = $this->helper->getSeasonStatsDBName($seasonId);

        // Step 1: Retrieve the overall leader with the highest stat for the season
        $overallLeader = DB::table( $seasonStatsDBName.' as player_season_stats')
            ->select(
                'player_season_stats.id',
                'player_season_stats.player_id',
                'player_season_stats.team_id',
                'player_season_stats.season_id',
                'player_season_stats.role',
                'player_season_stats.total_games',
                'player_season_stats.total_games_played',
                'player_season_stats.avg_minutes_per_game',
                'player_season_stats.avg_points_per_game',
                'player_season_stats.avg_rebounds_per_game',
                'player_season_stats.avg_assists_per_game',
                'player_season_stats.avg_steals_per_game',
                'player_season_stats.avg_blocks_per_game',
                'player_season_stats.avg_turnovers_per_game',
                'player_season_stats.avg_fouls_per_game',
                'player_season_stats.total_points',       // Add total stats here
                'player_season_stats.total_rebounds',     // Add total stats here
                'player_season_stats.total_assists',      // Add total stats here
                'player_season_stats.total_steals',       // Add total stats here
                'player_season_stats.total_blocks',       // Add total stats here
                'player_season_stats.total_turnovers',    // Add total stats here
                'player_season_stats.total_fouls',        // Add total stats here
                'players.is_rookie',
                'players.draft_status',
                'players.name as player_name',
                'teams.name as team_name',
                'teams.acronym as team_acronym'
            )
            ->join('players', 'player_season_stats.player_id', '=', 'players.id')
            ->join('teams', 'player_season_stats.team_id', '=', 'teams.id')
            ->where('player_season_stats.season_id', $seasonId)
            ->orderByDesc($randomStatKey) // Order by the randomized stat key (which could be a total or avg stat)
            ->limit(1)
            ->first();

        // Step 2: Retrieve the rookie leader with the highest stat for the season
        $rookieLeader = DB::table($seasonStatsDBName.' as player_season_stats')
            ->select(
                'player_season_stats.id',
                'player_season_stats.player_id',
                'player_season_stats.team_id',
                'player_season_stats.season_id',
                'player_season_stats.role',
                'player_season_stats.total_games',
                'player_season_stats.total_games_played',
                'player_season_stats.avg_minutes_per_game',
                'player_season_stats.avg_points_per_game',
                'player_season_stats.avg_rebounds_per_game',
                'player_season_stats.avg_assists_per_game',
                'player_season_stats.avg_steals_per_game',
                'player_season_stats.avg_blocks_per_game',
                'player_season_stats.avg_turnovers_per_game',
                'player_season_stats.avg_fouls_per_game',
                'player_season_stats.total_points',       // Add total stats here
                'player_season_stats.total_rebounds',     // Add total stats here
                'player_season_stats.total_assists',      // Add total stats here
                'player_season_stats.total_steals',       // Add total stats here
                'player_season_stats.total_blocks',       // Add total stats here
                'player_season_stats.total_turnovers',    // Add total stats here
                'player_season_stats.total_fouls',        // Add total stats here
                'players.is_rookie',
                'players.draft_status',
                'players.name as player_name',
                'teams.name as team_name',
                'teams.acronym as team_acronym'
            )
            ->join('players', 'player_season_stats.player_id', '=', 'players.id')
            ->join('teams', 'player_season_stats.team_id', '=', 'teams.id')
            ->where('players.is_rookie', true)
            ->where('player_season_stats.season_id', $seasonId)
            ->orderByDesc($randomStatKey) // Order by the randomized stat key (which could be a total or avg stat)
            ->limit(1)
            ->first();

        // Step 3: Handle case where either leader could be null
        $leaders = collect([$overallLeader, $rookieLeader])->filter(); // Filter out nulls

        if ($leaders->isEmpty()) {
            return null; // No valid leaders found
        }

        // Randomly select the leader
        $selectedLeader = $leaders->random();

        // Step 4: Fetch the selected stat value dynamically
        $statValue = $selectedLeader ? $selectedLeader->{$randomStatKey} : 0;

        // Build the message
        $message =  ($selectedLeader->is_rookie ? "Rookie" : "Overall") . " Season Leader in " . ucfirst($statType);

        // Prepare the response data
        $responseData = [
            'player_name' => $selectedLeader->player_name,
            'team_name' => $selectedLeader->team_name,
            'team_acronym' => $selectedLeader->team_acronym,
            'draft_status' => $selectedLeader->draft_status,
            'stat_type' => $statType,
            'stat_value' => $statValue,
            'message' => $message,
        ];

        return $responseData;
    }

    private function getMostFatiguePlayers($teamId){

        return DB::table('players')
            // ->select('name','fatigue')
            ->where('team_id',$teamId)
            ->where('fatigue','!=',0)
            ->limit(5)
            ->orderBy('fatigue','desc')
            ->pluck('name');
    }
    private function getIngameInjury($gameId)
    {
        return DB::table('injured_players_view as i')
            ->select('i.*', 'p.role', 'p.position')
            ->join('players as p', 'i.player_id', '=', 'p.id') // Join with player_ratings table
            ->where('game_id', $gameId)
            ->get();
    }
    private function getTeamRatingsPerSeason(int $seasonId,int $teamId, $gameId)
    {
        $playerStatsDBName = $this->helper->getPlayerStatsDatabaseName($seasonId);

        // Get team ratings for the given season using the player_ratings table
        $teamRatings = DB::table($playerStatsDBName.' as player_game_stats') // Changed table to player_game_stats
            // ->join('players as p', 'player_game_stats.player_id', '=', 'p.id') // Join with player_ratings table
            ->leftJoin('player_ratings as pr', function ($join) use ($seasonId) {
                $join->on('pr.player_id', '=', 'player_game_stats.player_id')
                    ->where('pr.season_id', '=', $seasonId - 1);
            })
            ->join('teams as t', 'player_game_stats.team_id', '=', 't.id')
            ->select(
                't.id as team_id',
                't.name as team_name',
                'player_game_stats.season_id',
                DB::raw('ROUND(AVG(pr.defense_rating)) as defense_rating'),
                DB::raw('ROUND(AVG(pr.shooting_rating)) as offense_rating'), // Assuming offense is shooting_rating
                DB::raw('ROUND(AVG(pr.passing_rating)) as passing_rating'),
                DB::raw('ROUND(AVG(pr.rebounding_rating)) as rebounding_rating'),
                DB::raw('ROUND(AVG(pr.overall_rating)) as overall_rating')
            )
            ->where('player_game_stats.season_id', $seasonId)  // Filter by season
            ->where('player_game_stats.team_id', $teamId)  // Filter by team_id (optional)
            ->where('player_game_stats.game_id', $gameId)  // Filter by game_id (optional)
            ->where('player_game_stats.is_reserved', 0)  // Filter by is_reserved (optional)
            ->where('player_game_stats.minutes','>', 0)  // Filter by is_reserved (optional)
            ->groupBy('t.id', 't.name', 'player_game_stats.season_id')
            ->get();

        if ($teamRatings->isEmpty()) {
            return response()->json(['message' => 'No team ratings found for this season', 'season_id' => $seasonId], 404);
        }

        return $teamRatings[0];
    }

    private function getTeamStreak(int $teamId, string $game_id, int $seasonId)
    {
        $scheduleViewTable = $this->helper->getScheduleViewDBName($seasonId);

        // Query to calculate the team's current winning or losing streak
        $streak = DB::table($scheduleViewTable.' as schedule_view')
            ->where(function ($query) use ($teamId) {
                $query->where('home_id', $teamId)
                    ->orWhere('away_id', $teamId);
            })
            ->where('status', 2)
            ->where('id', '<=', $game_id) // Get records with id less than or equal to game_id
            ->orderBy('id', 'desc') // Assuming game_id is the chronological identifier
            ->get();

        // Logic to determine streak type (winning or losing)
        $currentStreak = 0;
        $isWinningStreak = null;

        foreach ($streak as $game) {
            // Get the scores for the team and the opponent
            $teamScore = $game->home_id == $teamId ? $game->home_score : $game->away_score;
            $opponentScore = $game->home_id == $teamId ? $game->away_score : $game->home_score;

            // Determine win or loss
            if ($teamScore > $opponentScore) {
                // If it's a win
                if ($isWinningStreak === false) {
                    break; // Break if streak direction changes
                }
                $isWinningStreak = true; // Set streak type to winning
                $currentStreak++; // Increment the winning streak
            } else {
                // If it's a loss
                if ($isWinningStreak === true) {
                    break; // Break if streak direction changes
                }
                $isWinningStreak = false; // Set streak type to losing
                $currentStreak++; // Increment the losing streak
            }
        }

        // Determine the current streak output
        $streakResult = $currentStreak > 0 ? ($isWinningStreak ? 'W' . $currentStreak : 'L' . $currentStreak) : 'N0';

        return $streakResult;
    }
    
    public function getQuarterBreakDown($gameId,$seasonId)
    {
        $breakDownDBName = $this->helper->getGameBreakDownDBName($seasonId);
        // Fetch the head-to-head matchup from the head_to_head_matchups table using homeTeamId as team_id
        $breakDown = DB::table($breakDownDBName.' as bd')
            ->select(
                'bd.*',
                't.name as team_name',
                DB::raw('CASE WHEN bd.OT1 > 0 THEN 1 ELSE 0 END as is_ot')
            )
            ->join('teams as t','bd.team_id','=','t.id')
            ->where('game_id', $gameId)
            ->get(); // We expect at most one record, so using first()

        return $breakDown;
    }

    private function getHeadToHeadRecord($homeTeamId, $awayTeamId)
    {
        // Fetch the head-to-head matchup from the head_to_head_matchups table using homeTeamId as team_id
        $headToHead = DB::table('head_to_head')
            ->where('team_id', $homeTeamId)
            ->where('opponent_id', $awayTeamId)
            ->first(); // We expect at most one record, so using first()

        if (!$headToHead) {
            return [
                'home_team_wins' => 0,
                'away_team_wins' => 0,
                'match_count' => 0,
                'draws' => 0,
            ];
        }

        // Return the head-to-head record from the perspective of the home team
        return [
            'home_team_wins' => $headToHead->wins,
            'away_team_wins' => $headToHead->losses,
            'match_count' => $headToHead->losses + $headToHead->wins,
            'draws' => $headToHead->draws,
        ];
    }
   
}

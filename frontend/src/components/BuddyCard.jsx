/**
 * BuddyCard — displays a learner's companion ("buddy").
 * The learner chooses the species and nickname; level, XP, stats and stage come from
 * the API (GET /buddy → growth), worked out from their real activity.
 */
import { useState, useEffect } from 'react'
import { buddy as buddyApi } from '../lib/api'
import { useAuth } from '../contexts/AuthContext'
import { assignBuddy, RARITY_COLOURS, RARITY_BG, STAGE_STYLES } from '../lib/buddy'

const SEEN_LEVEL_KEY = 'archie.buddy.seenLevel'

export default function BuddyCard({ compact = false }) {
  const { user } = useAuth()
  const [buddy, setBuddy] = useState(null)
  const [growth, setGrowth] = useState(null)
  const [loading, setLoading] = useState(true)
  const [levelUp, setLevelUp] = useState(false)

  useEffect(() => {
    if (user?.id) loadBuddy()
  }, [user?.id])

  async function loadBuddy() {
    setLoading(true)
    try {
      let result = await buddyApi.get()
      if (!result.buddy_data) {
        // First time — assign a species deterministically from the user id
        result = await buddyApi.save(assignBuddy(String(user.id)))
      }
      setBuddy(result.buddy_data)
      setGrowth(result.growth)
      noteLevelUp(result.growth)
    } catch (err) {
      console.error('Buddy load failed:', err)
    } finally {
      setLoading(false)
    }
  }

  // Celebrate once when the server-reported level is higher than the last one seen here.
  function noteLevelUp(g) {
    if (!g) return
    const key = `${SEEN_LEVEL_KEY}.${user.id}`
    const seen = Number(localStorage.getItem(key) || 0)
    if (seen > 0 && g.level > seen) setLevelUp(true)
    localStorage.setItem(key, String(g.level))
  }

  if (loading) return <BuddySkeleton compact={compact} />
  if (!buddy?.species || !growth) return null

  const { species, nickname } = buddy
  const { level, xp_into_level, xp_for_next, xp_today, stage, next_stage, next_stage_level, stats } = growth
  const style = STAGE_STYLES[stage] || STAGE_STYLES.Hatchling
  const displayName = nickname || species.name
  const xpPct = Math.min(100, Math.round((xp_into_level / xp_for_next) * 100))
  const topStats = Object.entries(stats || {}).sort((a, b) => b[1] - a[1]).slice(0, 3)

  if (compact) {
    return (
      <div className={`rounded-2xl p-3 flex items-center gap-3 ${RARITY_BG[species.rarity]}`}>
        <span className={`text-3xl rounded-full ${style.ring}`}>{species.emoji}</span>
        <div className="flex-1 min-w-0">
          <p className="text-navy font-bold text-sm truncate">{displayName}</p>
          <p className={`text-xs font-semibold ${RARITY_COLOURS[species.rarity]}`}>{stage} · Lv {level}</p>
          <div className="mt-1 h-1.5 bg-gray-200 rounded-full overflow-hidden">
            <div className="h-full bg-gold rounded-full transition-all duration-500" style={{ width: `${xpPct}%` }} />
          </div>
        </div>
        {levelUp && (
          <span className="text-xs bg-gold text-navy font-bold px-2 py-1 rounded-full animate-bounce">LEVEL UP!</span>
        )}
      </div>
    )
  }

  return (
    <div className={`rounded-2xl p-5 shadow-sm ${RARITY_BG[species.rarity]}`}>
      {levelUp && (
        <div className="mb-3 bg-gold text-navy text-center text-sm font-bold py-2 rounded-xl animate-pulse">
          🎉 {displayName} reached Level {level}!
        </div>
      )}

      {/* Header */}
      <div className="flex items-center gap-4 mb-4">
        <div className={`leading-none rounded-full p-2 ${style.size} ${style.ring}`} aria-hidden="true">{species.emoji}</div>
        <div>
          <h3 className="text-navy font-bold text-lg">{displayName}</h3>
          {nickname && nickname !== species.name && (
            <p className="text-xs text-gray-400 -mt-0.5">{species.name}</p>
          )}
          <p className="text-sm">
            <span className={`font-bold ${RARITY_COLOURS[species.rarity]}`}>{species.rarity}</span>
            <span className={`ml-2 text-xs font-bold px-2 py-0.5 rounded-full ${style.badge}`}>{style.icon} {stage}</span>
          </p>
          <p className="text-xs text-gray-500 mt-0.5 italic">"{species.soul}"</p>
        </div>
      </div>

      {/* Level + XP */}
      <div className="mb-4">
        <div className="flex justify-between text-xs text-gray-500 mb-1">
          <span className="font-bold text-navy">Level {level}</span>
          <span>{xp_into_level} / {xp_for_next} XP</span>
        </div>
        <div className="h-2.5 bg-gray-200 rounded-full overflow-hidden">
          <div
            className="h-full bg-gold rounded-full transition-all duration-700"
            style={{ width: `${xpPct}%` }}
          />
        </div>
        <p className="mt-1 text-xs text-gray-500">
          {xp_today > 0 ? `+${xp_today} XP today` : 'Study today to earn XP'}
          {next_stage ? ` · becomes ${next_stage} at Level ${next_stage_level}` : ''}
        </p>
      </div>

      {/* Top Stats */}
      <div className="space-y-2">
        <p className="text-xs text-gray-400 uppercase tracking-wider font-semibold">Top Stats</p>
        {topStats.map(([stat, val]) => (
          <div key={stat} className="flex items-center gap-2">
            <span className="text-xs text-gray-500 w-24 font-semibold">{stat}</span>
            <div className="flex-1 h-2 bg-gray-200 rounded-full overflow-hidden">
              <div
                className="h-full rounded-full transition-all duration-700"
                style={{ width: `${val}%`, backgroundColor: species.colour }}
              />
            </div>
            <span className="text-xs text-navy font-bold w-6 text-right">{val}</span>
          </div>
        ))}
      </div>

      {/* Archie note */}
      <p className="mt-4 text-xs text-gray-400 italic text-center">
        Your companion grows when you chat with Archie, practise and open lessons. Keep the streak going.
      </p>
    </div>
  )
}

function BuddySkeleton({ compact }) {
  if (compact) return <div className="h-16 bg-gray-100 rounded-2xl animate-pulse" />
  return <div className="h-64 bg-gray-100 rounded-2xl animate-pulse" />
}

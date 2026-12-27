'use client'

import type { SupabaseClient } from '@supabase/supabase-js'
import { supabase } from '@/lib/mysql-shim-browser'

let client: SupabaseClient | null = null

/** Browser: shim MySQL via `/api/wali-query` (bukan supabase.co). */
export function getSupabaseBrowser(): SupabaseClient {
  if (process.env.NEXT_PUBLIC_MAINTENANCE_MODE === 'true') {
    throw new Error('Portal dalam pemeliharaan.')
  }
  if (!client) {
    client = supabase as unknown as SupabaseClient
  }
  return client
}
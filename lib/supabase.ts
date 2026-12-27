import 'server-only'

import type { SupabaseClient } from '@supabase/supabase-js'
import { pemeliharaanAktif } from '@/lib/pemeliharaan'
import { supabase } from '@/lib/mysql-shim-core'

export function getSupabase(): SupabaseClient {
  if (pemeliharaanAktif()) {
    throw new Error('Portal dalam pemeliharaan.')
  }
  return supabase as unknown as SupabaseClient
}
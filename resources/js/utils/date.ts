/**
 * Date au format AAAA-MM-JJ dans le fuseau du navigateur. toISOString() donne
 * la date UTC : la veille entre minuit et 1 h au Maroc.
 */
export function toIsoDate(date: Date = new Date()): string {
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')

  return `${date.getFullYear()}-${month}-${day}`
}

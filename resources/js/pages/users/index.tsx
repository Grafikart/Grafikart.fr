import { Link } from "@inertiajs/react"
import {
  CheckCircle2Icon,
  CircleXIcon,
  HandCoinsIcon,
  MailClockIcon,
  MoreHorizontalIcon,
  Trash2Icon,
  UserLockIcon,
  UserPlusIcon,
  UsersIcon,
  XCircleIcon,
} from "lucide-react"
import route from "@/actions/App/Http/Cms/TransactionController.ts"
import UserController from "@/actions/App/Http/Cms/UserController"
import { withLayout } from "@/components/layout.tsx"
import { PageTitle } from "@/components/page-title.tsx"
import { Button } from "@/components/ui/button.tsx"
import { ButtonLink } from "@/components/ui/button-link.tsx"
import { Card, CardContent } from "@/components/ui/card"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu.tsx"
import { Pagination } from "@/components/ui/pagination.tsx"
import { SimpleChart } from "@/components/ui/simple-chart.tsx"
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from "@/components/ui/table.tsx"
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs"
import { Tooltip, TooltipContent, TooltipTrigger } from "@/components/ui/tooltip"
import { formatDate } from "@/lib/date.ts"
import type {
  DailyData,
  MonthlyData,
  PaginatedData,
  UserRowData,
} from "@/types"
import { clsx } from "clsx"

type Props = {
  pagination: PaginatedData<UserRowData>
  months?: MonthlyData[]
  days?: DailyData[]
  banned_filter: boolean
}

export default withLayout<Props>(
  (props) => {
    return (
      <div className="space-y-6">
        <PageTitle>Utilisateurs</PageTitle>
        {props.months && props.days && (
          <Chart months={props.months} days={props.days} />
        )}
        <div className="space-y-4">
          <div className="flex items-center justify-between">
            <h1 className="flex items-center gap-2 font-semibold text-xl">
              <UsersIcon className="text-primary" />
              Utilisateurs {props.banned_filter ? "bannis" : ""}
            </h1>
            {!props.banned_filter && (
              <ButtonLink
                href={UserController.index({
                  query: { banned: "1" },
                })}
                variant="secondary"
              >
                <UserLockIcon />
                Bannis
              </ButtonLink>
            )}
          </div>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead className="w-10">ID</TableHead>
                <TableHead>Pseudo</TableHead>
                <TableHead>Email</TableHead>
                <TableHead>Inscription</TableHead>
                <TableHead>Premium</TableHead>
                <TableHead>IP</TableHead>
                <TableHead className="text-end">Actions</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {props.pagination.data.map((item) => (
                <Item item={item} key={item.id} />
              ))}
            </TableBody>
          </Table>
          <Pagination pagination={props.pagination} />
        </div>
      </div>
    )
  },
  {
    breadcrumb: [{ label: "Utilisateurs", href: UserController.index() }],
  },
)

function Item({ item }: { item: UserRowData }) {
  return (
    <TableRow className="group">
      <TableCell className="text-muted-foreground">{item.id}</TableCell>
      <TableCell>{item.username}</TableCell>
      <TableCell>
        <div className={clsx("flex items-center gap-2", item.emailVerifiedAt === null && 'text-muted-foreground')}>
          {item.email}
          {item.emailVerifiedAt === null && (
            <Tooltip>
              <TooltipTrigger
                render={
                  <Link
                    href={UserController.verifyEmail(item.id)}
                    aria-label={`Activer le compte de ${item.username}`}
                    onBefore={() => window.confirm("Voulez vous vraiment activer ce compte ?")}
                  />
                }
              >
                <MailClockIcon className="size-4" />
              </TooltipTrigger>
              <TooltipContent>Activer le compte</TooltipContent>
            </Tooltip>
          )}
        </div>
      </TableCell>
      <TableCell>{formatDate(item.createdAt)}</TableCell>
      <TableCell>
        {item.isPremium ? (
          <CheckCircle2Icon className="size-4 fill-success text-background" />
        ) : (
          <CircleXIcon className="size-4 fill-ring text-background" />
        )}
      </TableCell>
      <TableCell>{item.lastLoginIp}</TableCell>
      <TableCell className="text-end">
        <DropdownMenu>
          <DropdownMenuTrigger
            render={<Button variant="ghost" size="icon" aria-label={`Actions pour ${item.username}`} />}
          >
            <MoreHorizontalIcon />
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end">
            <DropdownMenuItem
              className="w-full"
              render={<Link href={route.index({ query: { q: `user:${item.id}` } })} />}
            >
              <HandCoinsIcon />
              Transactions
            </DropdownMenuItem>
            <DropdownMenuItem
              className="w-full"
              disabled={item.isBanned || item.isPremium}
              variant="destructive"
              render={
                <Link
                  href={UserController.destroy(item.id)}
                  onBefore={() => window.confirm("Voulez-vous vraiment bannir cet utilisateur ?")}
                />
              }
            >
              <XCircleIcon />
              {item.isBanned ? "Banni !" : "Bannir"}
            </DropdownMenuItem>
            <DropdownMenuItem
              className="w-full"
              disabled={item.hasTransactions}
              variant="destructive"
              render={
                <Link
                  href={UserController.forceDestroy(item.id)}
                  onBefore={() => window.confirm(`Supprimer définitivement ${item.username} et ses données ?`)}
                />
              }
            >
              <Trash2Icon />
              {item.hasTransactions ? "Suppression impossible (transactions)" : "Supprimer"}
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      </TableCell>
    </TableRow>
  )
}

function Chart({ days, months }: Pick<Required<Props>, "days" | "months">) {
  return (
    <Tabs>
      <div className="flex items-center justify-between">
        <h1 className="mb-4 flex items-center gap-2 font-semibold text-xl">
          <UserPlusIcon className="text-primary" />
          Inscriptions
        </h1>
        <TabsList>
          <TabsTrigger value="month">30 derniers jours</TabsTrigger>
          <TabsTrigger value="year">24 derniers mois</TabsTrigger>
        </TabsList>
      </div>
      <Card>
        <CardContent className="py-0">
          <TabsContent value="month">
            <SimpleChart
              data={days}
              formatter={(v) => {
                return new Date(v.date).toLocaleDateString("fr-FR", {
                  month: "short",
                  day: "numeric",
                })
              }}
            />
          </TabsContent>
          <TabsContent value="year">
            <SimpleChart
              data={months}
              formatter={(v) => {
                return new Date(v.year, v.month - 1, 10).toLocaleDateString(
                  "fr-FR",
                  {
                    month: "long",
                  },
                )
              }}
            />
          </TabsContent>
        </CardContent>
      </Card>
    </Tabs>
  )
}
